<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Models\User;
use App\Models\School;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Examtype;
use App\Models\Exam;
use App\Models\Question;
use App\Models\ExamSession;
use App\Models\StudentAnswer;
use App\Services\ExamScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ExamRecalculateScoreTest extends TestCase
{
    use RefreshDatabase;

    private function createExamFixture(): array
    {
        $user = User::factory()->create(['name' => 'Andini Nazilatur']);
        $school = School::create(['name' => 'MAN 1 Banyuwangi', 'code' => 'SCH001', 'npsn' => '12345678', 'address' => 'Jl. Merdeka']);
        $grade = Grade::create(['name' => 'XI IPA 1', 'school_id' => $school->id]);
        $student = Student::create([
            'user_id' => $user->id,
            'school_id' => $school->id,
            'grade_id' => $grade->id,
            'nis' => '3091477003',
            'name' => 'Andini Nazilatur',
            'gender' => 'P',
            'p_birth' => 'Banyuwangi',
            'd_birth' => '2008-01-01',
            'address' => 'Banyuwangi',
        ]);

        $examType = Examtype::create([
            'title' => 'ASAS Ganjil',
            'start_time' => now(),
            'end_time' => now()->addDays(7),
            'is_active' => true,
            'is_global' => true,
        ]);

        $exam = Exam::create([
            'exam_type_id' => $examType->id,
            'title' => 'Bahasa Indonesia 11',
            'duration' => 90,
            'total_quest' => 2,
            'score_minimal' => 75,
            'created_by' => $user->id,
            'is_active' => true,
        ]);

        // Q1 initially had wrong key 'B' (student answered 'A')
        $q1 = Question::create([
            'exam_id' => $exam->id,
            'question_type_id' => '0',
            'question_text' => 'Apa ide pokok paragraf pertama?',
            'choices' => json_encode(['Opsi A', 'Opsi B', 'Opsi C']),
            'answer_key' => 'A', // Corrected answer key (was 'B')
            'points' => 10,
            'created_by' => $user->id,
        ]);

        // Q2 key is 'C', student answered 'C'
        $q2 = Question::create([
            'exam_id' => $exam->id,
            'question_type_id' => '0',
            'question_text' => 'Kalimat efektif ditunjukkan oleh nomor?',
            'choices' => json_encode(['Opsi A', 'Opsi B', 'Opsi C']),
            'answer_key' => 'C',
            'points' => 10,
            'created_by' => $user->id,
        ]);

        $submittedSession = ExamSession::create([
            'user_id' => $user->id,
            'exam_id' => $exam->id,
            'session_token' => 'token-submited-1',
            'started_at' => now()->subMinutes(45),
            'submited_at' => now(),
            'time_remaining' => 2700,
            'total_score' => 10.00, // Old score before Q1 key fix
            'status' => 'submited',
            'attempt_number' => 1,
        ]);

        StudentAnswer::create([
            'session_id' => $submittedSession->id,
            'answers' => [
                (string) $q1->id => 'A',
                (string) $q2->id => 'C',
            ],
            'essay_answers' => [],
            'total_answered' => 2,
        ]);

        // In-progress session should not be touched
        $user2 = User::factory()->create(['name' => 'Aulia Zahra']);
        Student::create([
            'user_id' => $user2->id,
            'school_id' => $school->id,
            'grade_id' => $grade->id,
            'nis' => '3105146549',
            'name' => 'Aulia Zahra',
            'gender' => 'P',
            'p_birth' => 'Banyuwangi',
            'd_birth' => '2008-02-02',
            'address' => 'Banyuwangi',
        ]);

        $progressSession = ExamSession::create([
            'user_id' => $user2->id,
            'exam_id' => $exam->id,
            'session_token' => 'token-progress-2',
            'started_at' => now()->subMinutes(10),
            'submited_at' => now()->subMinutes(10),
            'time_remaining' => 4800,
            'total_score' => 0.00,
            'status' => 'progress',
            'attempt_number' => 1,
        ]);

        return compact('exam', 'school', 'student', 'submittedSession', 'progressSession', 'q1', 'q2');
    }

    /** @test */
    public function dry_run_returns_audit_details_without_mutating_database()
    {
        $fixture = $this->createExamFixture();
        $service = app(ExamScoringService::class);

        $result = $service->recalculateExamScores($fixture['exam']->id, null, true);

        $this->assertTrue($result['dry_run']);
        $this->assertEquals(1, $result['total_sessions']);
        $this->assertEquals(1, $result['changed_count']);
        $this->assertEquals(0, $result['unchanged_count']);

        $item = $result['items'][0];
        $this->assertEquals('3091477003', $item['nis']);
        $this->assertEquals('Andini Nazilatur', $item['student_name']);
        $this->assertEquals('MAN 1 Banyuwangi', $item['school_name']);
        $this->assertEquals(10.0, $item['old_score']);
        $this->assertEquals(20.0, $item['new_score']);
        $this->assertEquals(10.0, $item['diff']);
        $this->assertTrue($item['changed']);
        $this->assertCount(2, $item['question_details']);
        $this->assertEquals(1, $item['question_details'][0]['question_no']);
        $this->assertEquals('A', $item['question_details'][0]['student_answer']);
        $this->assertEquals('A', $item['question_details'][0]['correct_answer']);
        $this->assertTrue($item['question_details'][0]['is_correct']);

        // Database must remain unchanged in dry-run mode
        $this->assertEquals(10.00, (float) $fixture['submittedSession']->fresh()->total_score);
    }

    /** @test */
    public function apply_mode_updates_submitted_session_scores_and_ignores_in_progress()
    {
        $fixture = $this->createExamFixture();
        $service = app(ExamScoringService::class);

        $result = $service->recalculateExamScores($fixture['exam']->id, $fixture['school']->id, false);

        $this->assertFalse($result['dry_run']);
        $this->assertEquals(1, $result['changed_count']);
        $this->assertEquals(20.00, (float) $fixture['submittedSession']->fresh()->total_score);
        $this->assertEquals(0.00, (float) $fixture['progressSession']->fresh()->total_score);
    }

    /** @test */
    public function numeric_student_answer_matches_one_based_choices_correctly()
    {
        $fixture = $this->createExamFixture();
        $q1 = $fixture['q1'];
        $q1->update([
            'choices' => json_encode(['1' => 'Opsi A', '2' => 'Opsi B', '3' => 'Opsi C']),
            'answer_key' => 'B',
        ]);

        // Student answered "2" (which is option 2 = B in 1-based choices)
        $fixture['submittedSession']->studentAnswer->update([
            'answers' => [
                (string) $q1->id => '2',
                (string) $fixture['q2']->id => '3', // 3 = C in 1-based? q2 is 0-based so keep 'C'
            ],
        ]);
        $fixture['submittedSession']->studentAnswer->update([
            'answers' => [
                (string) $q1->id => '2',
                (string) $fixture['q2']->id => 'C',
            ],
        ]);

        $service = app(ExamScoringService::class);
        $result = $service->recalculateExamScores($fixture['exam']->id, null, false);

        $this->assertEquals(20.00, (float) $fixture['submittedSession']->fresh()->total_score);
        $this->assertTrue($result['items'][0]['question_details'][0]['is_correct']);
        $this->assertEquals('B', $result['items'][0]['question_details'][0]['student_answer']);
    }
}
