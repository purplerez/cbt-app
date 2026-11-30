<?php

namespace App\Console\Commands;

use App\Models\Question;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NormalizeQuestionChoices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'exam:normalize-choices {--dry-run : Simulasi tanpa menyimpan perubahan ke database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Seragamkan seluruh indeks array choices (beserta choices_images dan choice_html) agar dimulai dari 1 (1-based)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $questions = Question::whereNotNull('choices')->orderBy('id')->get();

        $totalChecked = 0;
        $updatedCount = 0;
        $updates = [];

        foreach ($questions as $question) {
            $decoded = json_decode($question->choices, true);
            if (!is_array($decoded) || empty($decoded)) {
                continue;
            }

            $totalChecked++;
            $expectedKeys = array_map('strval', range(1, count($decoded)));
            $currentKeys = array_map('strval', array_keys($decoded));

            if ($currentKeys === $expectedKeys) {
                continue;
            }

            $newChoices = [];
            $idx = 1;
            $keyMap = [];
            foreach ($decoded as $oldKey => $val) {
                $newChoices[(string) $idx] = $val;
                $keyMap[(string) $oldKey] = (string) $idx;
                $idx++;
            }

            $newChoicesImages = $this->remapJsonByKeys($question->choices_images, $keyMap);
            $newChoiceHtml = $this->remapJsonByKeys($question->choice_html, $keyMap);

            $updates[] = [
                'question' => $question,
                'choices' => json_encode($newChoices),
                'choices_images' => $newChoicesImages,
                'choice_html' => $newChoiceHtml,
            ];
            $updatedCount++;
        }

        if (!$dryRun && !empty($updates)) {
            DB::transaction(function () use ($updates) {
                foreach ($updates as $item) {
                    $data = ['choices' => $item['choices']];
                    if ($item['choices_images'] !== null) {
                        $data['choices_images'] = $item['choices_images'];
                    }
                    if ($item['choice_html'] !== null) {
                        $data['choice_html'] = $item['choice_html'];
                    }
                    $item['question']->update($data);
                }
            });
        }

        $mode = $dryRun ? 'DRY-RUN' : 'APPLIED';
        $this->info("[{$mode}] Total soal diperiksa: {$totalChecked} | Soal dinormalisasi ke 1-based: {$updatedCount}");

        return self::SUCCESS;
    }

    private function remapJsonByKeys(?string $json, array $keyMap): ?string
    {
        if (!$json) {
            return null;
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded) || empty($decoded)) {
            return null;
        }

        $remapped = [];
        $fallbackIdx = 1;
        foreach ($decoded as $oldKey => $val) {
            $newKey = $keyMap[(string) $oldKey] ?? (string) $fallbackIdx;
            $remapped[$newKey] = $val;
            $fallbackIdx++;
        }

        return json_encode($remapped);
    }
}
