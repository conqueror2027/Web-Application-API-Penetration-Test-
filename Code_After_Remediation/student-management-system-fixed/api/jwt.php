<?php
/* Legacy JWT authentication is retired. The portal authorizes all requests
   with its server-managed PHP session in api/index.php. These disabled
   functions prevent accidental reuse of the original alg=none implementation.
*/
function jwt_issue(array $payload): string {
    throw new LogicException('JWT authentication is disabled; use the PHP session.');
}

function jwt_verify(string $token): ?array {
    return null;
}
