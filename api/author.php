<?php
/**
 * Author API (requires an authenticated AUTHOR session).
 *
 * Actions:
 *   GET  ?action=tracks      -> list tracks
 *   GET  ?action=my_papers   -> papers belonging to the signed-in author
 *   POST ?action=submit_paper-> multipart submission (fields + PDF/DOCX + co-authors)
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user   = require_auth(['AUTHOR']);
$conn   = get_db_connection();
$action = (string) ($_GET['action'] ?? '');

$authorId     = (int) ($user['author_id'] ?? 0);
$config       = rpms_config();
$uploadDir    = (string) $config['upload_dir'];
$maxBytes     = (int) $config['upload_max_bytes'];
$allowedExts  = $config['upload_allowed_extensions'];
$allowedMimes = $config['upload_allowed_mime_types'];

if ($authorId <= 0) {
    json_error('Your account is not linked to an author profile.', 403);
}

/* ============================================================
   TRACKS
   ============================================================ */

if ($action === 'tracks') {
    require_method('GET');

    try {
        $stmt = oci_parse_or_throw(
            $conn,
            'SELECT TRACK_ID, TRACK_NAME, DESCRIPTION FROM TRACK ORDER BY TRACK_ID'
        );
        oci_execute_or_throw($stmt);

        $tracks = [];

        while ($row = oci_fetch_assoc($stmt)) {
            $tracks[] = [
                'track_id'    => (int) $row['TRACK_ID'],
                'track_name'  => (string) $row['TRACK_NAME'],
                'description' => (string) ($row['DESCRIPTION'] ?? ''),
            ];
        }

        oci_free_statement($stmt);
        json_response(['success' => true, 'tracks' => $tracks]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

/* ============================================================
   MY PAPERS
   ============================================================ */

if ($action === 'my_papers') {
    require_method('GET');

    try {
        $stmt = oci_parse_or_throw(
            $conn,
            "SELECT
                P.PAPER_ID,
                P.TITLE,
                P.ABSTRACT,
                TO_CHAR(P.SUBMISSION_DATE, 'YYYY-MM-DD') AS SUBMISSION_DATE,
                P.PAGE_COUNT,
                P.PAPER_STATUS,
                P.TRACK_ID,
                NVL(T.TRACK_NAME, 'Unassigned') AS TRACK_NAME,
                P.DOCUMENT_PATH,
                P.DOCUMENT_NAME,
                (SELECT COUNT(*)
                   FROM REVIEW_ASSIGNMENT RA
                  WHERE RA.PAPER_ID = P.PAPER_ID) AS REVIEW_COUNT,
                (SELECT ROUND(AVG(R.SCORE), 1)
                   FROM REVIEW R
                   JOIN REVIEW_ASSIGNMENT RA2
                     ON R.ASSIGNMENT_ID = RA2.ASSIGNMENT_ID
                  WHERE RA2.PAPER_ID = P.PAPER_ID) AS AVG_SCORE
             FROM PAPER P
             JOIN AUTHOR_PAPER AP ON P.PAPER_ID = AP.PAPER_ID
             LEFT JOIN TRACK T ON P.TRACK_ID = T.TRACK_ID
            WHERE AP.AUTHOR_ID = :author_id
            ORDER BY P.SUBMISSION_DATE DESC, P.PAPER_ID DESC"
        );

        oci_bind_by_name($stmt, ':author_id', $authorId);
        oci_execute_or_throw($stmt);

        $papers = [];

        while ($row = oci_fetch_assoc($stmt)) {
            $papers[] = [
                'paper_id'        => (int) $row['PAPER_ID'],
                'title'           => (string) $row['TITLE'],
                'abstract'        => (string) $row['ABSTRACT'],
                'submission_date' => (string) $row['SUBMISSION_DATE'],
                'page_count'      => (int) $row['PAGE_COUNT'],
                'paper_status'    => (string) $row['PAPER_STATUS'],
                'track_id'        => (int) $row['TRACK_ID'],
                'track_name'      => (string) $row['TRACK_NAME'],
                'document_path'   => $row['DOCUMENT_PATH'] !== null ? (string) $row['DOCUMENT_PATH'] : null,
                'document_name'   => $row['DOCUMENT_NAME'] !== null ? (string) $row['DOCUMENT_NAME'] : null,
                'review_count'    => (int) $row['REVIEW_COUNT'],
                'avg_score'       => $row['AVG_SCORE'] !== null ? (float) $row['AVG_SCORE'] : null,
            ];
        }

        oci_free_statement($stmt);

        json_response([
            'success'   => true,
            'author_id' => $authorId,
            'count'     => count($papers),
            'papers'    => $papers,
        ]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

/* ============================================================
   SUBMIT PAPER
   ============================================================ */

if ($action === 'submit_paper') {
    require_method('POST');
    require_csrf();

    $title       = trim((string) ($_POST['title'] ?? ''));
    $abstract    = trim((string) ($_POST['abstract'] ?? ''));
    $trackId     = (int) ($_POST['track_id'] ?? 0);
    $pageCount   = (int) ($_POST['page_count'] ?? 0);
    $coauthors   = trim((string) ($_POST['coauthors'] ?? ''));

    if ($title === '' || $abstract === '' || $trackId <= 0 || $pageCount <= 0) {
        json_error('Title, abstract, track, and page count are all required.', 422);
    }

    if ($pageCount > 9999) {
        json_error('Page count is too large.', 422);
    }

    if (strlen($title) > 400) {
        json_error('Title must be 400 characters or fewer.', 422);
    }

    if (strlen($abstract) > 2000) {
        json_error('Abstract must be 2000 characters or fewer.', 422);
    }

    /* ---- Parse co-authors before moving the file ---- */

    $coauthorTokens = [];
    $seenTokens     = [];

    if ($coauthors !== '') {
        foreach (explode(',', $coauthors) as $rawToken) {
            $token = trim($rawToken);
            if ($token === '') {
                continue;
            }
            $key = strtolower($token);
            if (!isset($seenTokens[$key])) {
                $seenTokens[$key] = true;
                $coauthorTokens[] = $token;
            }
        }
    }

    if (count($coauthorTokens) > 20) {
        json_error('You can add at most 20 co-authors.', 422);
    }

    /* ---- Validate the uploaded document ---- */

    if (!isset($_FILES['paper_document']) || !is_array($_FILES['paper_document'])) {
        json_error('Please attach a paper document (PDF or DOCX).', 422);
    }

    $file        = $_FILES['paper_document'];
    $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($uploadError !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => 'The uploaded file is larger than the server allows.',
            UPLOAD_ERR_FORM_SIZE  => 'The uploaded file is larger than the form allows.',
            UPLOAD_ERR_PARTIAL    => 'The file was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE    => 'Please attach a paper document (PDF or DOCX).',
            UPLOAD_ERR_NO_TMP_DIR => 'The server is missing a temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
            UPLOAD_ERR_EXTENSION  => 'The upload was stopped by a server extension.',
        ];

        json_error($messages[$uploadError] ?? 'The file could not be uploaded.', 422);
    }

    $size = (int) ($file['size'] ?? 0);

    if ($size <= 0 || $size > $maxBytes) {
        json_error('The document must be larger than 0 bytes and no more than 10 MB.', 422);
    }

    $originalName = basename((string) ($file['name'] ?? 'document'));
    $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!in_array($extension, $allowedExts, true)) {
        json_error('Only PDF and DOCX files are allowed.', 422);
    }

    if (!is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        json_error('Invalid upload.', 422);
    }

    if (class_exists('finfo')) {
        $finfo    = new finfo(FILEINFO_MIME_TYPE);
        $detected = (string) $finfo->file((string) $file['tmp_name']);

        $mimeAllowed = in_array($detected, $allowedMimes, true);

        // Some PHP builds report DOCX files as application/zip.
        if (!$mimeAllowed && $extension === 'docx' && $detected === 'application/zip') {
            $mimeAllowed = true;
        }

        if (!$mimeAllowed) {
            json_error('The uploaded file does not look like a valid PDF or DOCX.', 422);
        }
    }

    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        json_error('The upload directory is not available.', 500);
    }

    if (!is_writable($uploadDir)) {
        json_error('The upload directory is not writable.', 500);
    }

    $storedName = 'paper_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file((string) $file['tmp_name'], $targetPath)) {
        json_error('Could not save the uploaded document.', 500);
    }

    $relativePath = 'uploads/' . $storedName;
    $documentName = substr($originalName, 0, 255);
    $paperId      = null;

    try {
        /* ---- Verify the track exists ---- */

        $trackStmt = oci_parse_or_throw(
            $conn,
            'SELECT TRACK_ID FROM TRACK WHERE TRACK_ID = :track_id'
        );
        oci_bind_by_name($trackStmt, ':track_id', $trackId);
        oci_execute_or_throw($trackStmt);

        if (!oci_fetch_assoc($trackStmt)) {
            @unlink($targetPath);
            oci_free_statement($trackStmt);
            json_error('The selected track does not exist.', 422);
        }
        oci_free_statement($trackStmt);

        /* ---- Insert the paper ---- */

        $paperStmt = oci_parse_or_throw(
            $conn,
            "INSERT INTO PAPER
                (PAPER_ID, TITLE, ABSTRACT, SUBMISSION_DATE, PAGE_COUNT,
                 PAPER_STATUS, TRACK_ID, DOCUMENT_PATH, DOCUMENT_NAME)
             VALUES
                (SEQ_PAPER.NEXTVAL, :title, :abstract, SYSDATE, :page_count,
                 'Submitted', :track_id, :document_path, :document_name)
             RETURNING PAPER_ID INTO :paper_id"
        );

        oci_bind_by_name($paperStmt, ':title', $title);
        oci_bind_by_name($paperStmt, ':abstract', $abstract);
        oci_bind_by_name($paperStmt, ':page_count', $pageCount);
        oci_bind_by_name($paperStmt, ':track_id', $trackId);
        oci_bind_by_name($paperStmt, ':document_path', $relativePath);
        oci_bind_by_name($paperStmt, ':document_name', $documentName);
        oci_bind_by_name($paperStmt, ':paper_id', $paperId, 20);

        oci_execute_or_throw($paperStmt, OCI_NO_AUTO_COMMIT);

        $paperId = (int) $paperId;

        /* ---- Link the submitting author as primary ---- */

        $primaryStmt = oci_parse_or_throw(
            $conn,
            "INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY)
             VALUES (:author_id, :paper_id, 'Y')"
        );
        oci_bind_by_name($primaryStmt, ':author_id', $authorId);
        oci_bind_by_name($primaryStmt, ':paper_id', $paperId);
        oci_execute_or_throw($primaryStmt, OCI_NO_AUTO_COMMIT);

        /* ---- Link co-authors (existing authors or newly created records) ---- */

        foreach ($coauthorTokens as $token) {
            $coauthorEmail = filter_var($token, FILTER_VALIDATE_EMAIL) ? strtolower($token) : null;
            $coauthorId    = null;

            $findStmt = oci_parse_or_throw(
                $conn,
                'SELECT AUTHOR_ID
                   FROM AUTHOR
                  WHERE LOWER(EMAIL) = LOWER(:term1)
                     OR LOWER(AUTHOR_NAME) = LOWER(:term2)'
            );
            oci_bind_by_name($findStmt, ':term1', $token);
            oci_bind_by_name($findStmt, ':term2', $token);
            oci_execute_or_throw($findStmt);

            $existing = oci_fetch_assoc($findStmt);
            oci_free_statement($findStmt);

            if ($existing) {
                $coauthorId = (int) $existing['AUTHOR_ID'];
            } else {
                $newAuthorId = null;
                $newAuthorStmt = oci_parse_or_throw(
                    $conn,
                    'INSERT INTO AUTHOR (AUTHOR_ID, AUTHOR_NAME, EMAIL, AFFILIATION)
                     VALUES (SEQ_AUTHOR.NEXTVAL, :author_name, :email, NULL)
                     RETURNING AUTHOR_ID INTO :author_id'
                );
                oci_bind_by_name($newAuthorStmt, ':author_name', $token);
                oci_bind_by_name($newAuthorStmt, ':email', $coauthorEmail);
                oci_bind_by_name($newAuthorStmt, ':author_id', $newAuthorId, 20);
                oci_execute_or_throw($newAuthorStmt, OCI_NO_AUTO_COMMIT);
                $coauthorId = (int) $newAuthorId;
                oci_free_statement($newAuthorStmt);
            }

            if ($coauthorId <= 0 || $coauthorId === $authorId) {
                continue;
            }

            $linkCheckStmt = oci_parse_or_throw(
                $conn,
                'SELECT COUNT(*) AS CNT
                   FROM AUTHOR_PAPER
                  WHERE AUTHOR_ID = :author_id
                    AND PAPER_ID = :paper_id'
            );
            oci_bind_by_name($linkCheckStmt, ':author_id', $coauthorId);
            oci_bind_by_name($linkCheckStmt, ':paper_id', $paperId);
            oci_execute_or_throw($linkCheckStmt);

            $linkCheck = oci_fetch_assoc($linkCheckStmt);
            oci_free_statement($linkCheckStmt);

            if ($linkCheck && (int) $linkCheck['CNT'] > 0) {
                continue;
            }

            $coauthorStmt = oci_parse_or_throw(
                $conn,
                "INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY)
                 VALUES (:author_id, :paper_id, 'N')"
            );
            oci_bind_by_name($coauthorStmt, ':author_id', $coauthorId);
            oci_bind_by_name($coauthorStmt, ':paper_id', $paperId);
            oci_execute_or_throw($coauthorStmt, OCI_NO_AUTO_COMMIT);
            oci_free_statement($coauthorStmt);
        }

        if (!oci_commit($conn)) {
            throw new RuntimeException('Commit failed while submitting the paper.');
        }

        oci_free_statement($paperStmt);
        oci_free_statement($primaryStmt);

        json_response([
            'success'  => true,
            'message'  => 'Paper submitted successfully.',
            'paper_id' => $paperId,
        ]);
    } catch (Throwable $e) {
        @oci_rollback($conn);
        @unlink($targetPath);
        fail_server($e);
    }
}

json_error('Invalid action.', 404);
