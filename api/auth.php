<?php
/**
 * Authentication API.
 *
 * Actions:
 *   GET  ?action=session  -> current session info + CSRF token
 *   POST ?action=login    -> authenticate with username or email
 *   POST ?action=register -> create an AUTHOR + APP_USER account
 *   POST ?action=logout   -> destroy the session
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$action = (string) ($_GET['action'] ?? '');

function role_redirect(string $role): string
{
    switch (strtoupper($role)) {
        case 'AUTHOR':
            return 'author.html';
        case 'REVIEWER':
            return 'reviewer.html';
        case 'EDITOR':
            return 'editor.html';
        case 'ADMIN':
            return 'admin.html';
        default:
            return 'index.html';
    }
}

if ($action === 'session') {
    require_method('GET');

    $user = current_user();

    if ($user === null) {
        json_response([
            'success'       => true,
            'authenticated' => false,
            'csrf_token'    => csrf_token(),
        ]);
    }

    json_response([
        'success'       => true,
        'authenticated' => true,
        'csrf_token'    => csrf_token(),
        'user_id'       => $user['user_id'],
        'username'      => $user['username'],
        'email'         => $user['email'],
        'role'          => $user['role'],
        'display_name'  => $user['display_name'],
        'author_id'     => $user['author_id'],
        'reviewer_id'   => $user['reviewer_id'],
        'redirect'      => role_redirect($user['role']),
    ]);
}

$conn = get_db_connection();

if ($action === 'register') {
    require_method('POST');
    require_csrf();

    $input = read_json_body();

    $name        = trim((string) ($input['name'] ?? ''));
    $email       = strtolower(trim((string) ($input['email'] ?? '')));
    $affiliation = trim((string) ($input['affiliation'] ?? ''));
    $username    = strtolower(trim((string) ($input['username'] ?? '')));
    $password    = (string) ($input['password'] ?? '');
    $password2   = (string) ($input['password2'] ?? '');

    if ($name === '' || $email === '' || $username === '' || $password === '') {
        json_error('Name, email, username, and password are required.', 422);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_error('Please enter a valid email address.', 422);
    }

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        json_error('Username must be 3-50 characters using letters, numbers, dot, underscore, or hyphen.', 422);
    }

    if (strlen($password) < 8) {
        json_error('Password must be at least 8 characters long.', 422);
    }

    if ($password2 !== '' && $password !== $password2) {
        json_error('Passwords do not match.', 422);
    }

    try {
        $checkStmt = oci_parse_or_throw(
            $conn,
            'SELECT COUNT(*) AS CNT
               FROM APP_USER
              WHERE LOWER(USERNAME) = LOWER(:username)
                 OR LOWER(EMAIL) = LOWER(:email)
                 OR LOWER(USERNAME) = LOWER(:email2)
                 OR LOWER(EMAIL) = LOWER(:username2)'
        );

        oci_bind_by_name($checkStmt, ':username', $username);
        oci_bind_by_name($checkStmt, ':email', $email);
        oci_bind_by_name($checkStmt, ':email2', $email);
        oci_bind_by_name($checkStmt, ':username2', $username);
        oci_execute_or_throw($checkStmt);

        $check = oci_fetch_assoc($checkStmt);
        oci_free_statement($checkStmt);

        if ($check && (int) $check['CNT'] > 0) {
            json_error('That username or email is already registered.', 409);
        }

        $authorId = null;
        $authorStmt = null;

        $authorCheck = oci_parse_or_throw(
            $conn,
            'SELECT AUTHOR_ID FROM AUTHOR WHERE LOWER(EMAIL) = LOWER(:email)'
        );
        oci_bind_by_name($authorCheck, ':email', $email);
        oci_execute_or_throw($authorCheck);

        $existingAuthor = oci_fetch_assoc($authorCheck);
        oci_free_statement($authorCheck);

        if ($existingAuthor) {
            // A co-author record may already exist from a previous submission.
            $authorId = (int) $existingAuthor['AUTHOR_ID'];
        } else {
            $authorStmt = oci_parse_or_throw(
                $conn,
                'INSERT INTO AUTHOR (AUTHOR_ID, AUTHOR_NAME, EMAIL, AFFILIATION)
                 VALUES (SEQ_AUTHOR.NEXTVAL, :name, :email, :affiliation)
                 RETURNING AUTHOR_ID INTO :author_id'
            );

            oci_bind_by_name($authorStmt, ':name', $name);
            oci_bind_by_name($authorStmt, ':email', $email);
            oci_bind_by_name($authorStmt, ':affiliation', $affiliation);
            oci_bind_by_name($authorStmt, ':author_id', $authorId, 20);

            oci_execute_or_throw($authorStmt, OCI_NO_AUTO_COMMIT);
            $authorId = (int) $authorId;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $userStmt = oci_parse_or_throw(
            $conn,
            'INSERT INTO APP_USER
                (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID)
             VALUES
                (SEQ_USER.NEXTVAL, :username, :email, :password_hash, \'AUTHOR\', :display_name, :author_id, NULL)'
        );

        oci_bind_by_name($userStmt, ':username', $username);
        oci_bind_by_name($userStmt, ':email', $email);
        oci_bind_by_name($userStmt, ':password_hash', $passwordHash);
        oci_bind_by_name($userStmt, ':display_name', $name);
        oci_bind_by_name($userStmt, ':author_id', $authorId);

        oci_execute_or_throw($userStmt, OCI_NO_AUTO_COMMIT);

        if (!oci_commit($conn)) {
            throw new RuntimeException('Commit failed while registering the account.');
        }

        oci_free_statement($userStmt);
        if ($authorStmt !== null) {
            oci_free_statement($authorStmt);
        }

        json_response([
            'success' => true,
            'message' => 'Author account created successfully. You can now sign in.',
        ]);
    } catch (Throwable $e) {
        @oci_rollback($conn);
        fail_server($e);
    }
}

if ($action === 'login') {
    require_method('POST');
    require_csrf();

    $input = read_json_body();

    $identifier = trim((string) ($input['username'] ?? $input['email'] ?? ''));
    $password   = (string) ($input['password'] ?? '');

    if ($identifier === '' || $password === '') {
        json_error('Enter your username/email and password.', 422);
    }

    try {
        $row = null;

        $stmt = oci_parse_or_throw(
            $conn,
            'SELECT USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE,
                    DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID
               FROM APP_USER
              WHERE LOWER(USERNAME) = LOWER(:identifier)'
        );

        oci_bind_by_name($stmt, ':identifier', $identifier);
        oci_execute_or_throw($stmt);
        $row = oci_fetch_assoc($stmt);
        oci_free_statement($stmt);

        if (!$row) {
            $stmt = oci_parse_or_throw(
                $conn,
                'SELECT USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE,
                        DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID
                   FROM APP_USER
                  WHERE LOWER(EMAIL) = LOWER(:identifier)'
            );

            oci_bind_by_name($stmt, ':identifier', $identifier);
            oci_execute_or_throw($stmt);
            $row = oci_fetch_assoc($stmt);
            oci_free_statement($stmt);
        }

        if (!$row || !password_verify($password, (string) $row['PASSWORD_HASH'])) {
            json_error('Invalid username/email or password.', 401);
        }

        session_regenerate_id(true);

        $_SESSION = [];
        $_SESSION['user_id']      = (int) $row['USER_ID'];
        $_SESSION['username']     = (string) $row['USERNAME'];
        $_SESSION['email']        = (string) $row['EMAIL'];
        $_SESSION['role']         = strtoupper((string) $row['ROLE']);
        $_SESSION['display_name'] = (string) $row['DISPLAY_NAME'];
        $_SESSION['author_id']    = $row['AUTHOR_ID'] !== null ? (int) $row['AUTHOR_ID'] : null;
        $_SESSION['reviewer_id']  = $row['REVIEWER_ID'] !== null ? (int) $row['REVIEWER_ID'] : null;
        $_SESSION['csrf_token']   = bin2hex(random_bytes(32));

        json_response([
            'success'      => true,
            'message'      => 'Signed in successfully.',
            'role'         => $_SESSION['role'],
            'display_name' => $_SESSION['display_name'],
            'redirect'     => role_redirect($_SESSION['role']),
            'csrf_token'   => $_SESSION['csrf_token'],
        ]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

if ($action === 'logout') {
    require_method('POST');
    require_csrf();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax',
        ]);
    }

    session_destroy();

    json_response(['success' => true, 'message' => 'Signed out.']);
}

json_error('Invalid action.', 404);
