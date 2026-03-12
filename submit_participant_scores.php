<?php
session_start();
require_once 'db_connection.php';

header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Judge') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Get POST data
$event_id = $_POST['event_id'] ?? 0;
$judge_id = $_POST['judge_id'] ?? 0;
$participant_id = $_POST['participant_id'] ?? 0;
$scores = $_POST['scores'] ?? [];

error_log("Received submission - Event: $event_id, Judge: $judge_id, Participant: $participant_id");
error_log("Scores data: " . print_r($scores, true));

// Validation
if (!$event_id || !$judge_id || !$participant_id) {
    error_log("Missing required data");
    echo json_encode(['success' => false, 'message' => 'Missing required data']);
    exit();
}

if (empty($scores)) {
    error_log("No scores provided");
    echo json_encode(['success' => false, 'message' => 'No scores provided']);
    exit();
}

try {
    $pdo->beginTransaction();
    
    $success_count = 0;
    $processed_criteria = [];
    
    foreach ($scores as $pid => $criteria_scores) {
        // Only process scores for the specified participant
        if ($pid != $participant_id) {
            error_log("Skipping participant $pid - expected $participant_id");
            continue;
        }
        
        foreach ($criteria_scores as $criteria_id => $score_value) {
            if (!empty($score_value) && $score_value !== '') {
                $score = floatval($score_value);
                $criteria_id = intval($criteria_id);
                
                error_log("Processing score - Participant: $pid, Criteria: $criteria_id, Score: $score");
                
                // Validate score range (0-100)
                if ($score < 0 || $score > 100) {
                    error_log("Invalid score range: $score");
                    continue;
                }
                
                // Validate criteria exists
                $stmt = $pdo->prepare("SELECT criteria_id FROM criteria WHERE criteria_id = ? AND event_id = ?");
                $stmt->execute([$criteria_id, $event_id]);
                if (!$stmt->fetch()) {
                    error_log("Invalid criteria: $criteria_id for event: $event_id");
                    continue;
                }
                
                // Check if score already exists for this judge, participant, and criteria
                $stmt = $pdo->prepare("SELECT score_id FROM scores WHERE event_id = ? AND participant_id = ? AND criteria_id = ? AND judge_id = ?");
                $stmt->execute([$event_id, $participant_id, $criteria_id, $judge_id]);
                $existing_score = $stmt->fetch();
                
                if ($existing_score) {
                    // Update existing score
                    $stmt = $pdo->prepare("UPDATE scores SET score = ?, created_at = NOW() WHERE score_id = ?");
                    $result = $stmt->execute([$score, $existing_score['score_id']]);
                    error_log("Updated existing score - Result: " . ($result ? 'success' : 'failure'));
                } else {
                    // Insert new score
                    $stmt = $pdo->prepare("INSERT INTO scores (event_id, participant_id, criteria_id, judge_id, score, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $result = $stmt->execute([$event_id, $participant_id, $criteria_id, $judge_id, $score]);
                    error_log("Inserted new score - Result: " . ($result ? 'success' : 'failure'));
                }
                
                $success_count++;
                $processed_criteria[] = $criteria_id;
            }
        }
    }
    
    $pdo->commit();
    
    error_log("Submission completed - Success count: $success_count");
    
    if ($success_count > 0) {
        echo json_encode([
            'success' => true, 
            'message' => "Successfully submitted {$success_count} scores for this participant!",
            'count' => $success_count,
            'criteria' => $processed_criteria
        ]);
    } else {
        echo json_encode([
            'success' => false, 
            'message' => "No valid scores were submitted. Please check your scores and try again."
        ]);
    }
    
} catch (PDOException $e) {
    $pdo->rollBack();
    error_log("Database error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    $pdo->rollBack();
    error_log("General error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>