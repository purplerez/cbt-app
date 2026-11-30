<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Question;
use App\Models\ExamSession;
use App\Models\StudentAnswer;
use App\Helpers\AnswerKeyHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExamScoringService
{
     /**
      * Calculate comprehensive exam score
      * 
      * @param \Illuminate\Database\Eloquent\Collection $questions
      * @param array $answers
      * @param array $essayAnswers
      * @return array
      */
     public function calculateScore($questions, $answers, $essayAnswers)
     {
          $totalScore = 0;
          $maxScore = 0;
          $answeredQuestions = 0;
          $scoreBreakdown = [
               'multiple_choice' => ['correct' => 0, 'total' => 0, 'score' => 0, 'max_score' => 0],
               'essay' => ['answered' => 0, 'correct' => 0, 'total' => 0, 'score' => 0, 'max_score' => 0],
               'true_false' => ['correct' => 0, 'total' => 0, 'score' => 0, 'max_score' => 0],
               'complex_multiple' => ['correct' => 0, 'total' => 0, 'score' => 0, 'max_score' => 0]
          ];

          $detailedResults = [];

          foreach ($questions as $question) {
               $questionId = (string)$question->id;
               $questionType = (int)$question->question_type_id;
               $points = (float)$question->points;
               $maxScore += $points;

               $result = $this->scoreQuestion($question, $answers, $essayAnswers);

               $detailedResults[] = [
                    'question_id' => $question->id,
                    'question_type' => $questionType,
                    'question_type_label' => $question->getQuestionTypeLabelAttribute(),
                    'points' => $points,
                    'earned_points' => $result['earned_points'],
                    'is_correct' => $result['is_correct'],
                    'is_answered' => $result['is_answered'],
                    'student_answer' => $result['student_answer'],
                    'correct_answer' => $question->answer_key
               ];

               if ($result['is_answered']) {
                    $answeredQuestions++;
               }

               $totalScore += $result['earned_points'];

               // Update breakdown based on question type
               $this->updateScoreBreakdown($scoreBreakdown, $questionType, $points, $result);
          }

          $percentage = $maxScore > 0 ? round(($totalScore / $maxScore) * 100, 2) : 0;
          $grade = $this->calculateGrade($percentage);

          return [
               'total_score' => round($totalScore, 2),
               'max_score' => round($maxScore, 2),
               'percentage' => $percentage,
               'grade' => $grade,
               'total_questions' => $questions->count(),
               'answered_questions' => $answeredQuestions,
               'unanswered_questions' => $questions->count() - $answeredQuestions,
               'score_breakdown' => $scoreBreakdown,
               'detailed_results' => $detailedResults
          ];
     }

     /**
      * Score individual question
      * 
      * @param Question $question
      * @param array $answers
      * @param array $essayAnswers
      * @return array
      */
     private function scoreQuestion($question, $answers, $essayAnswers)
     {
          $questionId = (string)$question->id;
          $questionType = (int)$question->question_type_id;
          $points = (float)$question->points;

          $isAnswered = false;
          $isCorrect = false;
          $earnedPoints = 0;
          $studentAnswer = null;

          $isOneBasedChoices = false;
          if ($question->choices) {
               $decodedChoices = json_decode($question->choices, true);
               if (is_array($decodedChoices) && !empty($decodedChoices)) {
                    $isOneBasedChoices = ((string) array_key_first($decodedChoices) === '1');
               }
          }

          switch ($questionType) {
               case 0: // Multiple Choice (Single Answer)
               case 2: // True/False
                    if (isset($answers[$questionId]) && $answers[$questionId] !== null && $answers[$questionId] !== '') {
                         $isAnswered = true;
                         $studentAnswer = $answers[$questionId];

                         // Normalize both answers to letter format and compare
                         $isCorrect = AnswerKeyHelper::compareAnswers($studentAnswer, $question->answer_key, $isOneBasedChoices);

                         if ($isCorrect) {
                              $earnedPoints = $points;
                         }
                    }
                    break;

               case 1: // Complex Multiple Choice (Multiple Answers)
                    if (isset($answers[$questionId]) && !empty($answers[$questionId])) {
                         $isAnswered = true;
                         $studentAnswer = $answers[$questionId];

                         // Calculate partial score for complex multiple choice
                         $scoreResult = AnswerKeyHelper::calculatePartialScore(
                              $studentAnswer,
                              $question->answer_key,
                              $points,
                              $isOneBasedChoices
                         );

                         $earnedPoints = $scoreResult['points'];
                         $isCorrect = $scoreResult['is_correct'];
                    }
                    break;

               case 3: // Essay
                    if (isset($essayAnswers[$questionId]) && !empty(trim($essayAnswers[$questionId]))) {
                         $isAnswered = true;
                         $studentAnswer = $essayAnswers[$questionId];

                         // Auto-scoring for essay based on exact match or keyword matching
                         if (!empty($question->answer_key)) {
                              $correctAnswer = trim($question->answer_key);
                              $studentAnswerTrimmed = trim($studentAnswer);

                              // Check for exact match (case-insensitive, ignore punctuation)
                              if ($this->isExactMatch($studentAnswerTrimmed, $correctAnswer)) {
                                   $isCorrect = true;
                                   $earnedPoints = $points;
                              } else {
                                   // Fallback to keyword matching for partial scoring
                                   $keywordMatch = $this->calculateAnswerSimilarity($studentAnswerTrimmed, $correctAnswer);

                                   if ($keywordMatch >= 80) {
                                        // 80% keyword match = full points
                                        $isCorrect = true;
                                        $earnedPoints = $points;
                                   } elseif ($keywordMatch >= 60) {
                                        // 60-79% keyword match = partial points (80%)
                                        $isCorrect = false;
                                        $earnedPoints = $points * 0.8;
                                   } elseif ($keywordMatch >= 40) {
                                        // 40-59% keyword match = partial points (50%)
                                        $isCorrect = false;
                                        $earnedPoints = $points * 0.5;
                                   } else {
                                        // Below 40% = no points
                                        $isCorrect = false;
                                        $earnedPoints = 0;
                                   }
                              }
                         } else {
                              $earnedPoints = 0;
                         }
                    }
                    break;
          }

          return [
               'is_answered' => $isAnswered,
               'is_correct' => $isCorrect,
               'earned_points' => $earnedPoints,
               'student_answer' => $studentAnswer
          ];
     }

     private function updateScoreBreakdown(&$scoreBreakdown, $questionType, $points, $result)
     {
          switch ($questionType) {
               case 0: // Multiple Choice
                    $scoreBreakdown['multiple_choice']['total']++;
                    $scoreBreakdown['multiple_choice']['max_score'] += $points;
                    if ($result['is_correct']) {
                         $scoreBreakdown['multiple_choice']['correct']++;
                    }
                    $scoreBreakdown['multiple_choice']['score'] += $result['earned_points'];
                    break;

               case 1: // Complex Multiple Choice
                    $scoreBreakdown['complex_multiple']['total']++;
                    $scoreBreakdown['complex_multiple']['max_score'] += $points;
                    if ($result['is_correct']) {
                         $scoreBreakdown['complex_multiple']['correct']++;
                    }
                    $scoreBreakdown['complex_multiple']['score'] += $result['earned_points'];
                    break;

               case 2: // True/False
                    $scoreBreakdown['true_false']['total']++;
                    $scoreBreakdown['true_false']['max_score'] += $points;
                    if ($result['is_correct']) {
                         $scoreBreakdown['true_false']['correct']++;
                    }
                    $scoreBreakdown['true_false']['score'] += $result['earned_points'];
                    break;

               case 3: // Essay
                    $scoreBreakdown['essay']['total']++;
                    $scoreBreakdown['essay']['max_score'] += $points;
                    if ($result['is_answered']) {
                         $scoreBreakdown['essay']['answered']++;
                    }
                    if ($result['is_correct']) {
                         $scoreBreakdown['essay']['correct'] = ($scoreBreakdown['essay']['correct'] ?? 0) + 1;
                    }
                    $scoreBreakdown['essay']['score'] += $result['earned_points'];
                    break;
          }
     }

     private function calculateAnswerSimilarity($studentAnswer, $correctAnswer)
     {
          // Normalize both answers (lowercase, remove extra spaces and punctuation)
          $studentAnswerNormalized = $this->normalizeText($studentAnswer);
          $correctAnswerNormalized = $this->normalizeText($correctAnswer);

          if ($studentAnswerNormalized === $correctAnswerNormalized) {
               return 100;
          }

          $keywords = array_filter(explode(' ', $correctAnswerNormalized));

          if (empty($keywords)) {
               return 0;
          }

          $matchedKeywords = 0;
          $totalKeywords = count($keywords);

          foreach ($keywords as $keyword) {
               if (strpos($studentAnswerNormalized, $keyword) !== false) {
                    $matchedKeywords++;
               }
          }

          $matchPercentage = ($matchedKeywords / $totalKeywords) * 100;

          return $matchPercentage;
     }

     /**
      * Check if student answer exactly matches the correct answer
      * (case-insensitive, ignores punctuation and extra spaces)
      * 
      * This method handles various text normalization to ensure fair grading:
      * - Case insensitive: "JAKARTA" matches "jakarta" and "Jakarta"
      * - Punctuation agnostic: "Paris Van Java" matches "paris van java!!!"
      * - Space normalization: "Bhinneka  Tunggal   Ika" matches "bhinneka tunggal ika"
      * - Unicode support: Works with Indonesian characters
      * 
      * Examples:
      * - "JAKARTA" (key) matches "jakarta" (student) ✓
      * - "Merah Putih" (key) matches "merah putih" (student) ✓
      * - "H2O" (key) matches "h2o" (student) ✓
      * - "17-08-1945" (key) matches "17 08 1945" (student) ✓ (after punctuation removal)
      * 
      * @param string $studentAnswer
      * @param string $correctAnswer
      * @return bool
      */
     private function isExactMatch($studentAnswer, $correctAnswer)
     {
          $normalizedStudent = $this->normalizeText($studentAnswer);
          $normalizedCorrect = $this->normalizeText($correctAnswer);

          return $normalizedStudent === $normalizedCorrect;
     }

     /**
      * Normalize text for comparison
      * 
      * @param string $text
      * @return string
      */
     private function normalizeText($text)
     {
          // Convert to lowercase
          $text = mb_strtolower($text, 'UTF-8');

          // Remove extra whitespaces
          $text = preg_replace('/\s+/', ' ', $text);

          // Remove punctuation
          $text = preg_replace('/[^\p{L}\p{N}\s]/u', '', $text);

          // Trim
          $text = trim($text);

          return $text;
     }

     /**
      * Calculate letter grade based on percentage
      * 
      * @param float $percentage
      * @return array
      */
     private function calculateGrade($percentage)
     {
          if ($percentage >= 90) {
               return ['letter' => 'A', 'description' => 'Sangat Baik'];
          } elseif ($percentage >= 80) {
               return ['letter' => 'B', 'description' => 'Baik'];
          } elseif ($percentage >= 70) {
               return ['letter' => 'C', 'description' => 'Cukup'];
          } elseif ($percentage >= 60) {
               return ['letter' => 'D', 'description' => 'Kurang'];
          } else {
               return ['letter' => 'E', 'description' => 'Sangat Kurang'];
          }
     }

     /**
      * Get exam statistics for admin
      * 
      * @param int $examId
      * @return array
      */
     public function getExamStatistics($examId)
     {
          $sessions = ExamSession::where('exam_id', $examId)
               ->where('status', 'submited')
               ->get();

          if ($sessions->isEmpty()) {
               return [
                    'total_participants' => 0,
                    'average_score' => 0,
                    'highest_score' => 0,
                    'lowest_score' => 0,
                    'pass_rate' => 0,
                    'grade_distribution' => []
               ];
          }

          $scores = $sessions->pluck('total_score');
          $averageScore = $scores->avg();
          $highestScore = $scores->max();
          $lowestScore = $scores->min();

          // Calculate pass rate (assuming 60% is passing)
          $passingScores = $scores->filter(function ($score) {
               return $score >= 60;
          });
          $passRate = ($passingScores->count() / $sessions->count()) * 100;

          // Grade distribution
          $gradeDistribution = [];
          foreach ($sessions as $session) {
               $percentage = $session->total_score;
               $grade = $this->calculateGrade($percentage);
               $gradeDistribution[$grade['letter']] = ($gradeDistribution[$grade['letter']] ?? 0) + 1;
          }

          return [
               'total_participants' => $sessions->count(),
               'average_score' => round($averageScore, 2),
               'highest_score' => round($highestScore, 2),
               'lowest_score' => round($lowestScore, 2),
               'pass_rate' => round($passRate, 2),
               'grade_distribution' => $gradeDistribution
          ];
     }

     /**
      * Recalculate scores for all submitted sessions of an exam.
      * Supports dry-run preview mode without mutating the database.
      *
      * @param int $examId
      * @param int|null $schoolId
      * @param bool $dryRun
      * @return array
      */
     public function recalculateExamScores(int $examId, ?int $schoolId = null, bool $dryRun = true): array
     {
          $exam = Exam::findOrFail($examId);
          $questions = Question::where('exam_id', $examId)->orderBy('id')->get();

          $questionMeta = [];
          foreach ($questions as $idx => $question) {
               $questionMeta[$question->id] = [
                    'no' => $idx + 1,
                    'snippet' => Str::limit(trim(strip_tags((string) $question->question_text)), 80),
               ];
          }

          $query = ExamSession::with(['studentAnswer', 'user.student.school', 'user.student.grade'])
               ->where('exam_id', $examId)
               ->where('status', 'submited');

          if ($schoolId !== null) {
               $query->whereHas('user.student', function ($q) use ($schoolId) {
                    $q->where('school_id', $schoolId);
               });
          }

          $sessions = $query->orderBy('id')->get();

          $items = [];
          $changedCount = 0;
          $unchangedCount = 0;
          $pendingUpdates = [];

          foreach ($sessions as $session) {
               $student = $session->user?->student;
               $studentAnswer = $session->studentAnswer;

               $answers = [];
               $essayAnswers = [];
               if ($studentAnswer) {
                    $answers = is_array($studentAnswer->answers)
                         ? $studentAnswer->answers
                         : (json_decode((string) $studentAnswer->answers, true) ?? []);
                    $essayAnswers = is_array($studentAnswer->essay_answers)
                         ? $studentAnswer->essay_answers
                         : (json_decode((string) $studentAnswer->essay_answers, true) ?? []);
               }

               $scoreResult = $this->calculateScore($questions, $answers, $essayAnswers);

               $oldScore = round((float) ($session->total_score ?? 0), 2);
               $newScore = round((float) $scoreResult['total_score'], 2);
               $diff = round($newScore - $oldScore, 2);
               $isChanged = abs($diff) > 0.001;

               if ($isChanged) {
                    $changedCount++;
                    $pendingUpdates[] = ['session' => $session, 'new_score' => $newScore];
               } else {
                    $unchangedCount++;
               }

               $questionDetails = [];
               foreach ($scoreResult['detailed_results'] as $detail) {
                    $qId = $detail['question_id'];
                    $qType = (int) $detail['question_type'];
                    $meta = $questionMeta[$qId] ?? ['no' => '-', 'snippet' => '-'];
                    $qModel = $questions->firstWhere('id', $qId);
                    $qChoices = $qModel && $qModel->choices ? json_decode($qModel->choices, true) : [];
                    $isOneBased = is_array($qChoices) && !empty($qChoices) && ((string) array_key_first($qChoices) === '1');

                    $studentAnsFormatted = $this->formatAnswerForAudit($detail['student_answer'], $qType, false, $isOneBased);
                    $correctAnsFormatted = $this->formatAnswerForAudit($detail['correct_answer'], $qType, true, false);

                    $questionDetails[] = [
                         'question_no' => $meta['no'],
                         'question_id' => $qId,
                         'question_snippet' => $meta['snippet'],
                         'question_type' => $detail['question_type_label'],
                         'student_answer' => $studentAnsFormatted,
                         'correct_answer' => $correctAnsFormatted,
                         'is_correct' => (bool) $detail['is_correct'],
                         'is_answered' => (bool) $detail['is_answered'],
                         'earned_points' => round((float) $detail['earned_points'], 2),
                         'max_points' => round((float) $detail['points'], 2),
                    ];
               }

               $items[] = [
                    'session_id' => $session->id,
                    'nis' => $student?->nis ?? '-',
                    'student_name' => $student?->name ?? $session->user?->name ?? '-',
                    'school_name' => $student?->school?->name ?? '-',
                    'grade_name' => $student?->grade?->name ?? '-',
                    'old_score' => $oldScore,
                    'new_score' => $newScore,
                    'diff' => $diff,
                    'changed' => $isChanged,
                    'max_score' => round((float) $scoreResult['max_score'], 2),
                    'question_details' => $questionDetails,
               ];
          }

          if (!$dryRun && !empty($pendingUpdates)) {
               DB::transaction(function () use ($pendingUpdates) {
                    foreach ($pendingUpdates as $update) {
                         $update['session']->update(['total_score' => $update['new_score']]);
                    }
               });
          }

          return [
               'exam_id' => $exam->id,
               'exam_title' => $exam->title,
               'dry_run' => $dryRun,
               'total_sessions' => $sessions->count(),
               'changed_count' => $changedCount,
               'unchanged_count' => $unchangedCount,
               'items' => $items,
          ];
     }

     /**
      * Format raw/normalized answer value into readable text for audit display.
      */
     private function formatAnswerForAudit($value, int $questionType, bool $isCorrectKey, bool $oneBased = false): string
     {
          if ($value === null || $value === '' || $value === []) {
               return '-';
          }

          if ($questionType === 3) {
               return Str::limit(trim(strip_tags((string) $value)), 80);
          }

          $normalized = $isCorrectKey
               ? AnswerKeyHelper::normalizeAnswerKey($value, $questionType)
               : AnswerKeyHelper::normalizeStudentAnswer($value, $oneBased);

          if (is_array($normalized)) {
               return empty($normalized) ? '-' : implode(', ', $normalized);
          }

          return ($normalized === null || $normalized === '') ? '-' : (string) $normalized;
     }
}
