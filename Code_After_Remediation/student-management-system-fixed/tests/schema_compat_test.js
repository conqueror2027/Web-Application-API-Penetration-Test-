// Offline regression check for the original SQL dump and secured student API.
// This is not a substitute for a browser / PHP / MySQL retest.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const api = fs.readFileSync(path.join(root, 'api/index.php'), 'utf8');
const sql = fs.readFileSync(path.join(root, 'student_system.sql'), 'utf8');
const main = fs.readFileSync(path.join(root, 'js/main.js'), 'utf8');

const studentTable = sql.match(/CREATE TABLE `students` \(([\s\S]*?)\) ENGINE=/)?.[1];
assert.ok(studentTable, 'Student table must exist in the shipped SQL dump');
const selected = api.match(/const STUDENT_COLUMNS = '([^']+)'/)?.[1];
assert.ok(selected, 'Secure student projection must be defined');

for (const column of selected.split(',')) {
  assert.ok(studentTable.includes(`\`${column}\``), `Missing selected student field: ${column}`);
}

// The original SQL dump lacks `photo`, unlike tables created by setup.php.
// Avoid a 500 on Dashboard/Profile by returning a null photo placeholder.
assert.match(api, /SHOW COLUMNS FROM students LIKE 'photo'/);
assert.match(api, /NULL AS photo/);
assert.match(api, /SELECT '\.studentSelectColumns\(\)/);

// Preserve original UI page routing while authorizing it with server identity.
assert.match(main, /page === "student-profile" && authenticatedUser\.role === "admin"/);
assert.match(main, /page === "view-student" && authenticatedUser\.role === "student"/);
assert.match(main, /await getCurrentUser\(\)/);

console.log('PASS: original database schema compatibility and secured UI navigation.');
