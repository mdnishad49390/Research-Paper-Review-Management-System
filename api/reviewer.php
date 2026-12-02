<?php
/**
 * Reviewer API (requires an authenticated REVIEWER session).
 *
 * Actions:
 *   GET  ?action=my_assignments -> assignments for the signed-in reviewer
 *   POST ?action=submit_review  -> submit a score/recommendation for an assignment
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user       = require_auth(['REVIEWER']);
$reviewerId = (int) ($user['reviewer_id'] ?? 0);
$conn       = get_db_connection();
$action     = (string) ($_GET['action'] ?? '');

if ($reviewerId <= 0) {
    json_error('Your account is not linked to a reviewer profile.', 403);
}

if ($action === 'my_assignments') {
    require_method('GET');

    try {
        $stmt = oci_parse_or_throw(
            $conn,
            "SELECT
                RA.ASSIGNMENT_ID,
                TO_CHAR(RA.ASSIGNMENT_DATE, 'YYYY-MM-DD') AS ASSIGNMENT_DATE,
                RA.ASSIGNMENT_STATUS,
                RA.PAPER_ID,
                P.TITLE,
                P.ABSTRACT,
                P.PAGE_COUNT,
                P.PAPER_STATUS,
                P.TRACK_ID,
                NVL(T.TRACK_NAME, 'Unassigned') AS TRACK_NAME,
                R.SCORE,
                R.RECOMMENDATION,
                R.COMMENTS
             FROM REVIEW_ASSIGNMENT RA
             JOIN PAPER P ON RA.PAPER_ID = P.PAPER_ID
             LEFT JOIN TRACK T ON P.TRACK_ID = T.TRACK_ID
             LEFT JOIN REVIEW R ON RA.ASSIGNMENT_ID = R.ASSIGNMENT_ID
            WHERE RA.REVIEWER_ID = :reviewer_id
            ORDER BY RA.ASSIGNMENT_DATE DESC, RA.ASSIGNMENT_ID DESC"
        );

        oci_bind_by_name($stmt, ':reviewer_id', $reviewerId);
        oci_execute_or_throw($stmt);

        $assignments = [];

        while ($row = oci_fetch_assoc($stmt)) {
            $assignments[] = [
                'assignment_id'     => (int) $row['ASSIGNMENT_ID'],
                'assignment_date'   => (string) $row['ASSIGNMENT_DATE'],
                'assignment_status' => (string) $row['ASSIGNMENT_STATUS'],
                'paper_id'          => (int) $row['PAPER_ID'],
                'title'             => (string) $row['TITLE'],
                'abstract'          => (string) $row['ABSTRACT'],
                'page_count'        => (int) $row['PAGE_COUNT'],
                'paper_status'      => (string) $row['PAPER_STATUS'],
                'track_id'          => (int) $row['TRACK_ID'],
                'track_name'        => (string) $row['TRACK_NAME'],
                'score'             => $row['SCORE'] !== null ? (int) $row['SCORE'] : null,
                'recommendation'    => $row['RECOMMENDATION'] !== null ? (string) $row['RECOMMENDATION'] : null,
                'comments'          => $row['COMMENTS'] !== null ? (string) $row['COMMENTS'] : null,
            ];
        }

        oci_free_statement($stmt);

        json_response([
            'success'     => true,
            'reviewer_id' => $reviewerId,
            'count'       => count($assignments),
            'assignments' => $assignments,
        ]);
    } catch (Throwable $e) {
        fail_server($e);
    }
}

if ($action === 'submit_review') {
    require_method('POST');
    require_csrf();

    $input = read_json_body();

    $assignmentId   = (int) ($input['assignment_id'] ?? 0);
    $score          = (int) ($input['score'] ?? 0);
    $recommendation = trim((string) ($input['recommendation'] ?? ''));
    $comments       = trim((string) ($input['comments'] ?? ''));

    $allowedRecommendations = ['Accept', 'Minor Revision', 'Major Revision', 'Reject'];

    if ($assignmentId <= 0 || $score <= 0 || $recommendation === '' || $comments === '') {
        json_error('All review fields must be provided.', 422);
    }

    if ($score < 1 || $score > 10) {
        json_error('Score must be between 1 and 10.', 422);
    }

    if (!in_array($recommendation, $allowedRecommendations, true)) {
        json_error('Invalid recommendation.', 422);
    }

    if (strlen($comments) > 2000) {
        json_error('Comments must be 2000 characters or fewer.', 422);
    }

    try {
        $checkStmt = oci_parse_or_throw(
            $conn,
            'SELECT ASSIGNMENT_ID, ASSIGNMENT_STATUS, PAPER_ID
               FROM REVIEW_ASSIGNMENT
              WHERE ASSIGNMENT_ID = :assignment_id
                AND REVIEWER_ID = :reviewer_id'
        );

        oci_bind_by_name($checkStmt, ':assignment_id', $assignmentId);
        oci_bind_by_name($checkStmt, ':reviewer_id', $reviewerId);
        oci_execute_or_throw($checkStmt);

        $assignment = oci_fetch_assoc($checkStmt);
        oci_free_statement($checkStmt);

        if (!$assignment) {
            json_error('This assignment does not belong to the current reviewer.', 404);
        }

        $assignmentStatus = strtoupper(trim((string) $assignment['ASSIGNMENT_STATUS']));
        $paperId          = (int) $assignment['PAPER_ID'];

        if ($assignmentStatus === 'COMPLETED') {
            json_error('This assignment has already been completed.', 409);
        }

        $duplicateStmt = oci_parse_or_throw(
            $conn,
            'SELECT REVIEW_ID FROM REVIEW WHERE ASSIGNMENT_ID = :assignment_id'
        );
        oci_bind_by_name($duplicateStmt, ':assignment_id', $assignmentId);
        oci_execute_or_throw($duplicateStmt);

        $existingReview = oci_fetch_assoc($duplicateStmt);
        oci_free_statement($duplicateStmt);

        if ($existingReview) {
            json_error('A review already exists for this assignment.', 409);
        }

        $reviewStmt = oci_parse_or_throw(
            $conn,
            'INSERT INTO REVIEW
                (REVIEW_ID, REVIEW_DATE, SCORE, COMMENTS, RECOMMENDATION, ASSIGNMENT_ID)
             VALUES
                (SEQ_REVIEW.NEXTVAL, SYSDATE, :score, :comments, :recommendation, :assignment_id)'
        );

        oci_bind_by_name($reviewStmt, ':score', $score);
        oci_bind_by_name($reviewStmt, ':comments', $comments);
        oci_bind_by_name($reviewStmt, ':recommendation', $recommendation);
        oci_bind_by_name($reviewStmt, ':assignment_id', $assignmentId);

        oci_execute_or_throw($reviewStmt, OCI_NO_AUTO_COMMIT);

        $updateStmt = oci_parse_or_throw(
            $conn,
            "UPDATE REVIEW_ASSIGNMENT
                SET ASSIGNMENT_STATUS = 'Completed'
              WHERE ASSIGNMENT_ID = :assignment_id
                AND REVIEWER_ID = :reviewer_id"
        );

        oci_bind_by_name($updateStmt, ':assignment_id', $assignmentId);
        oci_bind_by_name($updateStmt, ':reviewer_id', $reviewerId);
        oci_execute_or_throw($updateStmt, OCI_NO_AUTO_COMMIT);

        // Make sure legacy submissions move out of the initial state.
        $paperStmt = oci_parse_or_throw(
            $conn,
            "UPDATE PAPER
                SET PAPER_STATUS = 'Under Review'
              WHERE PAPER_ID = :paper_id
                AND PAPER_STATUS = 'Submitted'"
        );
        oci_bind_by_name($paperStmt, ':paper_id', $paperId);
        oci_execute_or_throw($paperStmt, OCI_NO_AUTO_COMMIT);

        if (!oci_commit($conn)) {
            throw new RuntimeException('Commit failed while submitting the review.');
        }

        oci_free_statement($reviewStmt);
        oci_free_statement($updateStmt);
        oci_free_statement($paperStmt);

        json_response([
            'success'        => true,
            'message'        => 'Review submitted successfully.',
            'assignment_id'  => $assignmentId,
            'score'          => $score,
            'recommendation' => $recommendation,
        ]);
    } catch (Throwable $e) {
        @oci_rollback($conn);
        fail_server($e);
    }
}

json_error('Invalid action.', 404);
