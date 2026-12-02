<?php
/**
 * Editor API (requires an authenticated EDITOR or ADMIN session).
 *
 * Actions:
 *   GET  ?action=dashboard          -> summary counters
 *   GET  ?action=papers             -> all papers with review metrics
 *   GET  ?action=reviewers          -> reviewer directory with workload
 *   GET  ?action=pending_decisions  -> papers without a final decision
 *   POST ?action=assign_reviewer    -> create a REVIEW_ASSIGNMENT
 *   POST ?action=record_decision    -> insert/update DECISION and PAPER status
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user   = require_auth(['EDITOR', 'ADMIN']);
$conn   = get_db_connection();
$action = (string) ($_GET['action'] ?? '');

$validFinalStatuses = ['Accepted', 'Rejected', 'Revision Required'];

/* ============================================================
   DASHBOARD
   ============================================================ */

if ($action === 'dashboard') {
    require_method('GET');

    try {
        $stmt = oci_parse_or_throw(
            $conn,
            "SELECT
                (SELECT COUNT(*) FROM PAPER) AS TOTAL_PAPERS,
                (SELECT COUNT(*)
                   FROM PAPER P
                  WHERE NOT EXISTS (SELECT 1 FROM DECISION D WHERE D.PAPER_ID = P.PAPER_ID)) AS PENDING_DECISIONS,
                (SELECT COUNT(DISTINCT REVIEWER_ID)
                   FROM REVIEW_ASSIGNMENT
                  WHERE UPPER(ASSIGNMENT_STATUS) = 'PENDING') AS ACTIVE_REVIEWERS,
                (SELECT COUNT(*) FROM TRACK) AS TOTAL_TRACKS
             FROM DUAL"
        );
        oci_execute_or_throw($stmt);

        $row = oci_fetch_assoc($stmt);
        oci_free_statement($stmt);

        json_response([
            'success'           => true,
            'total_papers'      => (int) ($row['TOTAL_PAPERS'] ?? 0),
            'pending_decisions' => (int) ($row['PENDING_DECISIONS'] ?? 0),
            'active_reviewers'  => (int) ($row['ACTIVE_REVIEWERS'] ?? 0),
            'tracks'            => (int) ($row['TOTAL_TRACKS'] ?? 0),
        ]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

/* ============================================================
   PAPERS
   ============================================================ */

if ($action === 'papers') {
    require_method('GET');

    try {
        $stmt = oci_parse_or_throw(
            $conn,
            "SELECT
                P.PAPER_ID,
                P.TITLE,
                NVL(T.TRACK_NAME, 'Unassigned') AS TRACK_NAME,
                P.PAPER_STATUS,
                TO_CHAR(P.SUBMISSION_DATE, 'YYYY-MM-DD') AS SUBMISSION_DATE,
                (SELECT COUNT(*)
                   FROM REVIEW_ASSIGNMENT RA
                  WHERE RA.PAPER_ID = P.PAPER_ID) AS REVIEW_COUNT,
                (SELECT ROUND(AVG(R.SCORE), 1)
                   FROM REVIEW R
                   JOIN REVIEW_ASSIGNMENT RA2
                     ON R.ASSIGNMENT_ID = RA2.ASSIGNMENT_ID
                  WHERE RA2.PAPER_ID = P.PAPER_ID) AS AVG_SCORE
             FROM PAPER P
             LEFT JOIN TRACK T ON P.TRACK_ID = T.TRACK_ID
            ORDER BY P.PAPER_ID DESC"
        );
        oci_execute_or_throw($stmt);

        $papers = [];

        while ($row = oci_fetch_assoc($stmt)) {
            $papers[] = [
                'paper_id'        => (int) $row['PAPER_ID'],
                'title'           => (string) $row['TITLE'],
                'track_name'      => (string) $row['TRACK_NAME'],
                'paper_status'    => (string) $row['PAPER_STATUS'],
                'submission_date' => (string) $row['SUBMISSION_DATE'],
                'review_count'    => (int) $row['REVIEW_COUNT'],
                'avg_score'       => $row['AVG_SCORE'] !== null ? (float) $row['AVG_SCORE'] : null,
            ];
        }

        oci_free_statement($stmt);

        json_response([
            'success' => true,
            'count'   => count($papers),
            'papers'  => $papers,
        ]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

/* ============================================================
   REVIEWERS
   ============================================================ */

if ($action === 'reviewers') {
    require_method('GET');

    try {
        $stmt = oci_parse_or_throw(
            $conn,
            "SELECT
                R.REVIEWER_ID,
                R.REVIEWER_NAME,
                R.REVIEWER_EMAIL,
                NVL(R.EXPERTISE, 'General') AS EXPERTISE,
                (SELECT COUNT(*)
                   FROM REVIEW_ASSIGNMENT RA
                  WHERE RA.REVIEWER_ID = R.REVIEWER_ID
                    AND UPPER(RA.ASSIGNMENT_STATUS) = 'PENDING') AS ACTIVE_COUNT,
                (SELECT COUNT(*)
                   FROM REVIEW_ASSIGNMENT RA
                  WHERE RA.REVIEWER_ID = R.REVIEWER_ID) AS TOTAL_COUNT
             FROM REVIEWER R
            ORDER BY R.REVIEWER_ID"
        );
        oci_execute_or_throw($stmt);

        $reviewers = [];

        while ($row = oci_fetch_assoc($stmt)) {
            $reviewers[] = [
                'reviewer_id'        => (int) $row['REVIEWER_ID'],
                'name'               => (string) $row['REVIEWER_NAME'],
                'email'              => (string) $row['REVIEWER_EMAIL'],
                'expertise'          => (string) $row['EXPERTISE'],
                'active_assignments' => (int) $row['ACTIVE_COUNT'],
                'total_assignments'  => (int) $row['TOTAL_COUNT'],
            ];
        }

        oci_free_statement($stmt);

        json_response([
            'success'   => true,
            'count'     => count($reviewers),
            'reviewers' => $reviewers,
        ]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

/* ============================================================
   PENDING DECISIONS
   ============================================================ */

if ($action === 'pending_decisions') {
    require_method('GET');

    try {
        $stmt = oci_parse_or_throw(
            $conn,
            "SELECT
                P.PAPER_ID,
                P.TITLE,
                NVL(T.TRACK_NAME, 'Unassigned') AS TRACK_NAME,
                TO_CHAR(P.SUBMISSION_DATE, 'YYYY-MM-DD') AS SUBMISSION_DATE,
                COUNT(R.REVIEW_ID) AS REVIEW_COUNT,
                ROUND(AVG(R.SCORE), 1) AS AVG_SCORE
             FROM PAPER P
             LEFT JOIN TRACK T ON P.TRACK_ID = T.TRACK_ID
             LEFT JOIN REVIEW_ASSIGNMENT RA ON RA.PAPER_ID = P.PAPER_ID
             LEFT JOIN REVIEW R ON R.ASSIGNMENT_ID = RA.ASSIGNMENT_ID
            WHERE NOT EXISTS (SELECT 1 FROM DECISION D WHERE D.PAPER_ID = P.PAPER_ID)
            GROUP BY P.PAPER_ID, P.TITLE, T.TRACK_NAME, P.SUBMISSION_DATE
            ORDER BY P.PAPER_ID DESC"
        );
        oci_execute_or_throw($stmt);

        $papers = [];

        while ($row = oci_fetch_assoc($stmt)) {
            $papers[] = [
                'paper_id'        => (int) $row['PAPER_ID'],
                'title'           => (string) $row['TITLE'],
                'track_name'      => (string) $row['TRACK_NAME'],
                'submission_date' => (string) $row['SUBMISSION_DATE'],
                'review_count'    => (int) $row['REVIEW_COUNT'],
                'avg_score'       => $row['AVG_SCORE'] !== null ? (float) $row['AVG_SCORE'] : null,
                'recommendations' => '',
            ];
        }

        oci_free_statement($stmt);

        // Oracle 10g XE has no LISTAGG; aggregate recommendations in PHP.
        $recommendations = [];

        $recStmt = oci_parse_or_throw(
            $conn,
            "SELECT RA.PAPER_ID, R.RECOMMENDATION
               FROM REVIEW R
               JOIN REVIEW_ASSIGNMENT RA ON RA.ASSIGNMENT_ID = R.ASSIGNMENT_ID
              WHERE R.RECOMMENDATION IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM DECISION D WHERE D.PAPER_ID = RA.PAPER_ID)
              ORDER BY RA.PAPER_ID, R.REVIEW_ID"
        );
        oci_execute_or_throw($recStmt);

        while ($recRow = oci_fetch_assoc($recStmt)) {
            $pendingPaperId = (int) $recRow['PAPER_ID'];

            if (!isset($recommendations[$pendingPaperId])) {
                $recommendations[$pendingPaperId] = [];
            }

            $recommendations[$pendingPaperId][] = (string) $recRow['RECOMMENDATION'];
        }

        oci_free_statement($recStmt);

        foreach ($papers as &$paper) {
            $paper['recommendations'] = isset($recommendations[$paper['paper_id']])
                ? implode(', ', $recommendations[$paper['paper_id']])
                : '';
        }
        unset($paper);

        json_response([
            'success' => true,
            'count'   => count($papers),
            'papers'  => $papers,
        ]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

/* ============================================================
   ASSIGN REVIEWER
   ============================================================ */

if ($action === 'assign_reviewer') {
    require_method('POST');
    require_csrf();

    $input        = read_json_body();
    $paperId      = (int) ($input['paper_id'] ?? 0);
    $reviewerId   = (int) ($input['reviewer_id'] ?? 0);
    $assignmentAt = trim((string) ($input['assignment_date'] ?? ''));

    if ($paperId <= 0 || $reviewerId <= 0) {
        json_error('A paper and a reviewer are required.', 422);
    }

    if ($assignmentAt !== '') {
        $parsedDate = DateTime::createFromFormat('Y-m-d', $assignmentAt);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $assignmentAt) {
            json_error('Invalid assignment date. Use YYYY-MM-DD.', 422);
        }
    }

    try {
        $paperStmt = oci_parse_or_throw(
            $conn,
            'SELECT PAPER_STATUS FROM PAPER WHERE PAPER_ID = :paper_id'
        );
        oci_bind_by_name($paperStmt, ':paper_id', $paperId);
        oci_execute_or_throw($paperStmt);

        $paper = oci_fetch_assoc($paperStmt);
        oci_free_statement($paperStmt);

        if (!$paper) {
            json_error('Paper not found.', 404);
        }

        if (in_array(strtoupper((string) $paper['PAPER_STATUS']), ['ACCEPTED', 'REJECTED'], true)) {
            json_error('Reviewers cannot be assigned to a paper that already has a final decision.', 409);
        }

        $reviewerStmt = oci_parse_or_throw(
            $conn,
            'SELECT REVIEWER_ID FROM REVIEWER WHERE REVIEWER_ID = :reviewer_id'
        );
        oci_bind_by_name($reviewerStmt, ':reviewer_id', $reviewerId);
        oci_execute_or_throw($reviewerStmt);

        $reviewer = oci_fetch_assoc($reviewerStmt);
        oci_free_statement($reviewerStmt);

        if (!$reviewer) {
            json_error('Reviewer not found.', 404);
        }

        $duplicateStmt = oci_parse_or_throw(
            $conn,
            'SELECT ASSIGNMENT_ID
               FROM REVIEW_ASSIGNMENT
              WHERE REVIEWER_ID = :reviewer_id
                AND PAPER_ID = :paper_id'
        );
        oci_bind_by_name($duplicateStmt, ':reviewer_id', $reviewerId);
        oci_bind_by_name($duplicateStmt, ':paper_id', $paperId);
        oci_execute_or_throw($duplicateStmt);

        $duplicate = oci_fetch_assoc($duplicateStmt);
        oci_free_statement($duplicateStmt);

        if ($duplicate) {
            json_error('This reviewer is already assigned to the paper.', 409);
        }

        $assignmentId = null;

        $insertStmt = oci_parse_or_throw(
            $conn,
            "INSERT INTO REVIEW_ASSIGNMENT
                (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
             VALUES
                (SEQ_ASSIGNMENT.NEXTVAL, :reviewer_id, :paper_id,
                 NVL(TO_DATE(:assignment_date, 'YYYY-MM-DD'), SYSDATE), 'Pending')
             RETURNING ASSIGNMENT_ID INTO :assignment_id"
        );

        oci_bind_by_name($insertStmt, ':reviewer_id', $reviewerId);
        oci_bind_by_name($insertStmt, ':paper_id', $paperId);
        oci_bind_by_name($insertStmt, ':assignment_date', $assignmentAt);
        oci_bind_by_name($insertStmt, ':assignment_id', $assignmentId, 20);
        oci_execute_or_throw($insertStmt, OCI_NO_AUTO_COMMIT);

        $assignmentId = (int) $assignmentId;

        $statusStmt = oci_parse_or_throw(
            $conn,
            "UPDATE PAPER
                SET PAPER_STATUS = 'Under Review'
              WHERE PAPER_ID = :paper_id
                AND PAPER_STATUS IN ('Submitted', 'Revision Required')"
        );
        oci_bind_by_name($statusStmt, ':paper_id', $paperId);
        oci_execute_or_throw($statusStmt, OCI_NO_AUTO_COMMIT);

        if (!oci_commit($conn)) {
            throw new RuntimeException('Commit failed while assigning the reviewer.');
        }

        oci_free_statement($insertStmt);
        oci_free_statement($statusStmt);

        json_response([
            'success'       => true,
            'message'       => 'Reviewer assigned successfully.',
            'assignment_id' => $assignmentId,
        ]);
    } catch (Throwable $e) {
        @oci_rollback($conn);
        fail_server($e);
    }
}

/* ============================================================
   RECORD DECISION
   ============================================================ */

if ($action === 'record_decision') {
    require_method('POST');
    require_csrf();

    $input       = read_json_body();
    $paperId     = (int) ($input['paper_id'] ?? 0);
    $finalStatus = trim((string) ($input['final_status'] ?? ''));
    $decisionAt  = trim((string) ($input['decision_date'] ?? ''));
    $remarks     = trim((string) ($input['remarks'] ?? ''));

    if ($paperId <= 0 || $finalStatus === '' || $remarks === '') {
        json_error('Paper, final status, and remarks are required.', 422);
    }

    if (!in_array($finalStatus, $validFinalStatuses, true)) {
        json_error('Invalid final status.', 422);
    }

    if (strlen($remarks) > 1000) {
        json_error('Remarks must be 1000 characters or fewer.', 422);
    }

    if ($decisionAt !== '') {
        $parsedDate = DateTime::createFromFormat('Y-m-d', $decisionAt);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $decisionAt) {
            json_error('Invalid decision date. Use YYYY-MM-DD.', 422);
        }
    }

    try {
        $paperStmt = oci_parse_or_throw(
            $conn,
            'SELECT PAPER_ID FROM PAPER WHERE PAPER_ID = :paper_id'
        );
        oci_bind_by_name($paperStmt, ':paper_id', $paperId);
        oci_execute_or_throw($paperStmt);

        $paper = oci_fetch_assoc($paperStmt);
        oci_free_statement($paperStmt);

        if (!$paper) {
            json_error('Paper not found.', 404);
        }

        $existingStmt = oci_parse_or_throw(
            $conn,
            'SELECT DECISION_ID FROM DECISION WHERE PAPER_ID = :paper_id'
        );
        oci_bind_by_name($existingStmt, ':paper_id', $paperId);
        oci_execute_or_throw($existingStmt);

        $existing = oci_fetch_assoc($existingStmt);
        oci_free_statement($existingStmt);

        if ($existing) {
            $decisionStmt = oci_parse_or_throw(
                $conn,
                "UPDATE DECISION
                    SET FINAL_STATUS = :final_status,
                        DECISION_DATE = NVL(TO_DATE(:decision_date, 'YYYY-MM-DD'), SYSDATE),
                        REMARKS = :remarks,
                        DECIDED_BY = :decided_by
                  WHERE PAPER_ID = :paper_id"
            );
        } else {
            $decisionStmt = oci_parse_or_throw(
                $conn,
                "INSERT INTO DECISION
                    (DECISION_ID, PAPER_ID, FINAL_STATUS, DECISION_DATE, REMARKS, DECIDED_BY)
                 VALUES
                    (SEQ_DECISION.NEXTVAL, :paper_id, :final_status,
                     NVL(TO_DATE(:decision_date, 'YYYY-MM-DD'), SYSDATE), :remarks, :decided_by)"
            );
        }

        oci_bind_by_name($decisionStmt, ':paper_id', $paperId);
        oci_bind_by_name($decisionStmt, ':final_status', $finalStatus);
        oci_bind_by_name($decisionStmt, ':decision_date', $decisionAt);
        oci_bind_by_name($decisionStmt, ':remarks', $remarks);
        $decidedBy = (int) $user['user_id'];
        oci_bind_by_name($decisionStmt, ':decided_by', $decidedBy);
        oci_execute_or_throw($decisionStmt, OCI_NO_AUTO_COMMIT);

        $statusStmt = oci_parse_or_throw(
            $conn,
            'UPDATE PAPER SET PAPER_STATUS = :paper_status WHERE PAPER_ID = :paper_id'
        );
        oci_bind_by_name($statusStmt, ':paper_status', $finalStatus);
        oci_bind_by_name($statusStmt, ':paper_id', $paperId);
        oci_execute_or_throw($statusStmt, OCI_NO_AUTO_COMMIT);

        if (!oci_commit($conn)) {
            throw new RuntimeException('Commit failed while recording the decision.');
        }

        oci_free_statement($decisionStmt);
        oci_free_statement($statusStmt);

        json_response([
            'success'      => true,
            'message'      => 'Final decision recorded successfully.',
            'paper_id'     => $paperId,
            'final_status' => $finalStatus,
        ]);
    } catch (Throwable $e) {
        @oci_rollback($conn);
        fail_server($e);
    }
}

json_error('Invalid action.', 404);
