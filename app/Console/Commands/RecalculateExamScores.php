<?php

namespace App\Console\Commands;

use App\Services\ExamScoringService;
use Illuminate\Console\Command;

class RecalculateExamScores extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'exam:recalculate-scores
                            {exam_id : ID ujian yang akan dihitung ulang}
                            {--school_id= : Filter opsional berdasarkan ID sekolah/madrasah}
                            {--dry-run : Simulasi tanpa menyimpan perubahan ke database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hitung ulang nilai seluruh sesi ujian yang sudah disubmit berdasarkan kunci jawaban terbaru';

    /**
     * Execute the console command.
     */
    public function handle(ExamScoringService $scoringService): int
    {
        $examId = (int) $this->argument('exam_id');
        $schoolId = $this->option('school_id') ? (int) $this->option('school_id') : null;
        $dryRun = (bool) $this->option('dry-run');

        $modeLabel = $dryRun ? 'DRY-RUN (SIMULASI)' : 'APPLY (SIMPAN KE DB)';
        $this->info("[{$modeLabel}] Menghitung ulang nilai untuk Ujian ID: {$examId}...");

        $result = $scoringService->recalculateExamScores($examId, $schoolId, $dryRun);

        $this->line("Ujian: {$result['exam_title']}");
        $this->line("Total Sesi Selesai: {$result['total_sessions']} | Berubah: {$result['changed_count']} | Tetap: {$result['unchanged_count']}");

        if (!empty($result['items'])) {
            $rows = array_map(function ($item) {
                $diffPrefix = $item['diff'] > 0 ? '+' : '';
                return [
                    $item['nis'],
                    $item['student_name'],
                    $item['school_name'],
                    number_format($item['old_score'], 2),
                    number_format($item['new_score'], 2),
                    $diffPrefix . number_format($item['diff'], 2),
                    $item['changed'] ? 'BERUBAH' : 'TETAP',
                ];
            }, $result['items']);

            $this->table(
                ['NIS / NISN', 'Nama Siswa', 'Sekolah / Madrasah', 'Skor Awal', 'Skor Baru', 'Selisih', 'Status'],
                $rows
            );
        }

        if ($dryRun) {
            $this->warn('Mode dry-run aktif: belum ada perubahan yang disimpan ke database.');
        } else {
            $this->info("Selesai! {$result['changed_count']} nilai siswa berhasil diperbarui.");
        }

        return self::SUCCESS;
    }
}
