<?php
/* One-time credential migration for a database imported from student_system.sql.
   Run from XAMPP's PHP command line, NOT through a browser:
      php api/migrate_passwords.php
   Back up the database first. Never log the old plaintext passwords.
*/
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
require __DIR__ . '/db.php';

foreach (['admins' => 'id', 'students' => 'id'] as $table => $key) {
    $records = rows("SELECT `$key`, password_hash FROM `$table`");
    $count = 0;
    foreach ($records as $row) {
        if (password_get_info($row['password_hash'])['algo'] !== null) continue;
        $hashed = password_hash($row['password_hash'], PASSWORD_DEFAULT);
        run("UPDATE `$table` SET password_hash=? WHERE `$key`=?", 'ss', [$hashed, (string)$row[$key]]);
        $count++;
    }
    echo "$table: migrated $count credential(s)\n";
}
echo "Migration complete. Keep this script CLI-only.\n";
