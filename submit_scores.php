<?php
session_start();
require_once 'db_connection.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Judge') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$event_id = $_POST['event_id'] ?? 0;
$judge_id = $_POST['judge_id'] ?? 0;
$scores = $_POST['scores'] ?? [];

try {
    $pdo->beginTransaction();
    
    $success_count = 0;
    $error_count = 0;
    
    foreach ($scores as $participant_id => $criteria_scores) {
        foreach ($criteria_scores as $criteria_id => $score_value) {
            if (!empty($score_value)) {
                $score = floatval($score_value);
                
                // Validate score range
                if ($score < 0 || $score > 100) {
                    $error_count++;
                    continue;
                }
                
                // Check if score already exists
                $stmt = $pdo->prepare("SELECT score_id FROM scores WHERE event_id = ? AND participant_id = ? AND criteria_id = ? AND judge_id = ?");
                $stmt->execute([$event_id, $participant_id, $criteria_id, $judge_id]);
                $existing_score = $stmt->fetch();
                
                if ($existing_score) {
                    // Update existing score
                    $stmt = $pdo->prepare("UPDATE scores SET score = ?, created_at = NOW() WHERE score_id = ?");
                    $stmt->execute([$score, $existing_score['score_id']]);
                } else {
                    // Insert new score
                    $stmt = $pdo->prepare("INSERT INTO scores (event_id, participant_id, criteria_id, judge_id, score, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$event_id, $participant_id, $criteria_id, $judge_id, $score]);
                }
                
                $success_count++;
            }
        }
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => "Successfully submitted {$success_count} scores!" . ($error_count > 0 ? " {$error_count} scores were invalid and skipped." : ""),
        'count' => $success_count,
        'errors' => $error_count
    ]);
    
} catch (PDOException $e) {
    $pdo->rollBack();
    error_log("Score submission error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}