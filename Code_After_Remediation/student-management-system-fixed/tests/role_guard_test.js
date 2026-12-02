// Local, dependency-free UI authorization regression tests.
// Run: node tests/role_guard_test.js
// These simulate HTTP /auth/me responses. They do not replace a PHP/MySQL retest.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const api = fs.readFileSync(path.join(root, 'js/api.js'), 'utf8');
const main = fs.readFileSync(path.join(root, 'js/main.js'), 'utf8');
const backend = fs.readFileSync(path.join(root, 'api/index.php'), 'utf8');
const dataJs = fs.readFileSync(path.join(root, 'js/data.js'), 'utf8');
const studentJs = fs.readFileSync(path.join(root, 'js/student.js'), 'utf8');

async function simulate({ page, requiredRole, serverUser, storedRole }) {
  const events = {};
  const app = { innerHTML: '' };
  const button = () => ({ addEventListener() {} });
  const elements = new Map([
    ['#app', app], ['#logout', button()], ['#menu-toggle', button()],
    ['#sidebar-close', button()], ['#reset-data', button()],
    ['#content', { innerHTML: '' }], ['#search', { value: '' }]
  ]);
  const location = {
    search: '', redirectedTo: null,
    replace(destination) { this.redirectedTo = destination; }
  };
  const sessionStorage = {
    getItem(key) { return key === 'session' ? JSON.stringify({ role: storedRole, id: 'STU001' }) : null; },
    removeItem() {}
  };
  const document = {
    body: { dataset: { page, role: requiredRole } },
    addEventListener(name, cb) { events[name] = cb; },
    querySelector(selector) { return elements.get(selector) || null; },
    querySelectorAll() { return []; }
  };
  const context = vm.createContext({
    document, location, sessionStorage, URLSearchParams, setTimeout, console,
    window: { scrollTo() {} },
    async fetch(url) {
      assert.equal(url, 'api/index.php/auth/me');
      return serverUser
        ? { ok: true, json: async () => serverUser }
        : { ok: false, status: 401, json: async () => ({ error: 'Please log in first.' }) };
    }
  });
  vm.runInContext(api, context, { filename: 'js/api.js' });
  vm.runInContext(main, context, { filename: 'js/main.js' });
  await events.DOMContentLoaded();
  return { location, app, elements, context };
}

async function run() {
  const student = { role: 'student', id: 'STU001' };
  const admin = { role: 'admin', id: 'admin' };

  // Client-side role tampering cannot unlock the admin UI.
  let result = await simulate({ page: 'admin-dashboard', requiredRole: 'admin', serverUser: student, storedRole: 'admin' });
  assert.equal(result.location.redirectedTo, 'student-dashboard.html');
  assert.equal(result.app.innerHTML, '');

  // An unauthenticated visitor is redirected to the login page.
  result = await simulate({ page: 'admin-dashboard', requiredRole: 'admin', serverUser: null, storedRole: 'admin' });
  assert.equal(result.location.redirectedTo, 'admin-login.html');
  assert.equal(result.app.innerHTML, '');

  // Even a forged local role of student does not strip a real admin's permissions.
  result = await simulate({ page: 'admin-dashboard', requiredRole: 'admin', serverUser: admin, storedRole: 'student' });
  assert.equal(result.location.redirectedTo, null);
  assert.match(result.app.innerHTML, /Administrator/);

  result = await simulate({ page: 'student-dashboard', requiredRole: 'student', serverUser: student, storedRole: 'admin' });
  assert.equal(result.location.redirectedTo, null);
  assert.match(result.app.innerHTML, /Student · STU001/);

  // Static checks verify role restrictions are placed on the backend as well.
  assert.match(backend, /if \(\$method === 'GET' && \$action === 'me'\)\s*\{\s*requireLogin\(\);/);
  assert.match(backend, /function studentRoutes[\s\S]*?if \(\$id === null\) \{\s*requireAdmin\(\);/);
  assert.match(backend, /function gradeRoutes\([^)]*\): void \{\s*requireAdmin\(\);/);
  assert.match(backend, /if \(\$sub === 'grades'\) \{\s*requireSelfOrAdmin\(\$id\);/);
  assert.doesNotMatch(backend, /jwt_verify\(/);

  // Reflected/DOM-based XSS regression: search terms are safely encoded.
  result.elements.get('#search').value = '<img src=x onerror=alert(1)>';
  const tableMarkup = vm.runInContext('table({ columns: [{ label: "Name", key: "name" }], rows: [] })', result.context);
  assert.match(tableMarkup, /&lt;img src=x/);
  assert.doesNotMatch(tableMarkup, /<img src=x/);

  // Stored XSS regression: database-backed announcement title/body are escaped.
  vm.runInContext(dataJs, result.context, { filename: 'js/data.js' });
  vm.runInContext(studentJs, result.context, { filename: 'js/student.js' });
  result.context.fetch = async () => ({
    ok: true,
    json: async () => [{ title: '<img src=x onerror=alert(2)>', body: '<script>alert(3)</script>', tag: 'Test', date: 'Now' }]
  });
  await vm.runInContext('pages.announcements()', result.context);
  const announcementMarkup = result.elements.get('#content').innerHTML;
  assert.match(announcementMarkup, /&lt;img/);
  assert.match(announcementMarkup, /&lt;script&gt;/);
  assert.doesNotMatch(announcementMarkup, /<script>/);

  // SQLi/auth source regression (not a live MySQL query execution test).
  assert.match(backend, /rows\('SELECT \* FROM students WHERE id=\? OR email=\? LIMIT 1'/);
  assert.match(backend, /rows\('SELECT \* FROM admins WHERE username=\? LIMIT 1'/);
  assert.match(backend, /password_verify\(/);
  assert.match(backend, /unset\(\$s\['password_hash'\]\)/);
  console.log('PASS: role guards, reflected/stored XSS rendering, and SQL/auth source checks.');
  console.log('PENDING: live PHP/MySQL API authorization retest and screenshots.');
}

run().catch(err => { console.error(err); process.exitCode = 1; });
