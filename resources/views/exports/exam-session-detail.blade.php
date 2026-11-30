<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Detail Ujian Siswa</title>
    <style>
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 10px;
            color: #1f2937;
            margin: 18px;
            line-height: 1.4;
        }
        .header {
            border-bottom: 2px solid #1f2937;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .header h2 {
            margin: 0;
            font-size: 16px;
            color: #111827;
        }
        .header p {
            margin: 2px 0 0 0;
            font-size: 11px;
            color: #4b5563;
        }
        .info-box {
            background-color: #f9fafb;
            border: 1px solid #d1d5db;
            padding: 10px;
            margin-bottom: 16px;
        }
        .info-box h3 {
            margin: 0 0 8px 0;
            font-size: 12px;
            color: #111827;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }
        .info-table td {
            width: 50%;
            vertical-align: top;
            border: 1px solid #d1d5db;
            padding: 8px;
            background-color: #ffffff;
        }
        .info-table p {
            margin: 2px 0;
        }
        .label {
            font-weight: bold;
        }
        .section-title {
            font-size: 13px;
            font-weight: bold;
            margin: 0 0 8px 0;
            color: #111827;
        }
        .detail-table {
            width: 100%;
            border-collapse: collapse;
        }
        .detail-table th {
            background-color: #f3f4f6;
            color: #374151;
            font-size: 9px;
            text-transform: uppercase;
            text-align: left;
            padding: 6px;
            border: 1px solid #d1d5db;
        }
        .detail-table td {
            padding: 6px;
            border: 1px solid #d1d5db;
            vertical-align: top;
            word-wrap: break-word;
        }
        .choices-list {
            margin-top: 5px;
            color: #4b5563;
            font-size: 9px;
        }
        .choices-list div {
            margin-bottom: 2px;
        }
        .question-img {
            max-width: 180px;
            max-height: 140px;
            margin-top: 4px;
            border: 1px solid #d1d5db;
        }
        .text-green { color: #16a34a; font-weight: bold; }
        .text-red { color: #dc2626; font-weight: bold; }
        .text-yellow { color: #ca8a04; font-weight: bold; }
        .text-blue { color: #2563eb; font-weight: bold; }
        .nowrap { white-space: nowrap; }
    </style>
</head>
<body>
    <div class="header">
        <h2>Detail Ujian Siswa</h2>
        @if($session->exam)
            <p>Mata Pelajaran / Ujian: <strong>{{ $session->exam->title }}</strong></p>
        @endif
    </div>

    <div class="info-box">
        <h3>Informasi Siswa</h3>
        <table class="info-table">
            <tr>
                <td>
                    <p><span class="label">Nama:</span> {{ $session->student?->name ?? ($session->user?->name ?? '-') }}</p>
                    <p><span class="label">NIS:</span> {{ $session->student?->nis ?? '-' }}</p>
                    <p><span class="label">Kelas:</span> {{ $session->student?->grade?->name ?? '-' }}</p>
                </td>
                <td>
                    <p><span class="label">Waktu:</span>
                        {{ $session->started_at ? $session->started_at->format('d M Y H:i:s') : '-' }}
                        s/d
                        {{ $session->submited_at ? $session->submited_at->format('d M Y H:i:s') : 'Belum selesai' }}
                    </p>
                    <p><span class="label">Status:</span>
                        @if($session->status == 'submited')
                            <span class="text-green">Selesai</span>
                        @else
                            <span class="text-yellow">Sedang Mengerjakan</span>
                        @endif
                    </p>
                    <p><span class="label">Total Nilai:</span>
                        {{ isset($points_awarded) ? number_format($points_awarded, 2, ',', '.') : '0' }}
                        /
                        {{ isset($points_total) ? number_format($points_total, 2, ',', '.') : '0' }}
                        <strong>({{ isset($percentage) ? number_format($percentage, 2, ',', '.') : '0' }}%)</strong>
                    </p>
                </td>
            </tr>
        </table>
    </div>

    <div class="section-title">Detail Jawaban</div>
    <table class="detail-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 46%;">Soal</th>
                <th style="width: 14%;">Jawaban Siswa</th>
                <th style="width: 14%;">Kunci Jawaban</th>
                <th style="width: 10%;">Poin</th>
                <th style="width: 12%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($answers as $index => $answer)
                @php
                    $qtype = $answer['question_type'] ?? null;
                    $ans = $answer['answer'] ?? null;
                    $aw = $answer['points_awarded'] ?? 0;
                    $pp = $answer['points_possible'] ?? 0;
                    $isCorrect = $answer['is_correct'] ?? null;
                @endphp
                <tr>
                    <td class="nowrap">{{ $index + 1 }}</td>
                    <td>
                        <div>{!! nl2br($answer['question_text']) !!}</div>

                        @if(!empty($answer['question_image']))
                            @php
                                $imgPath = public_path('storage/' . $answer['question_image']);
                            @endphp
                            @if(file_exists($imgPath))
                                <div>
                                    <img src="{{ $imgPath }}" alt="Gambar Soal" class="question-img">
                                </div>
                            @endif
                        @endif

                        @if(!empty($answer['choices']))
                            <div class="choices-list">
                                @php
                                    $firstChoiceKey = array_key_first($answer['choices']);
                                    $offset = ($firstChoiceKey === 0 || $firstChoiceKey === '0') ? 1 : 0;
                                @endphp
                                @foreach($answer['choices'] as $key => $choice)
                                    @php
                                        $choiceLabel = is_numeric($key) ? chr(64 + (int)$key + $offset) : $key;
                                    @endphp
                                    <div><strong>{{ $choiceLabel }}.</strong> {!! nl2br($choice) !!}</div>
                                @endforeach
                            </div>
                        @endif
                    </td>
                    <td>
                        @if(in_array($qtype, [0, 1, 2]))
                            @if(is_array($ans))
                                {{ implode(', ', $ans) }}
                            @else
                                {{ $ans ?? '-' }}
                            @endif
                        @else
                            {{ $ans ?? '-' }}
                        @endif
                    </td>
                    <td>
                        {{ is_array($answer['correct_answer']) ? implode(', ', $answer['correct_answer']) : ($answer['correct_answer'] ?? '-') }}
                    </td>
                    <td class="nowrap">
                        {{ (floor($aw) == $aw) ? (int)$aw : number_format($aw, 2, ',', '.') }}
                        /
                        {{ (floor($pp) == $pp) ? (int)$pp : number_format($pp, 2, ',', '.') }}
                    </td>
                    <td class="nowrap">
                        @if($ans === null)
                            <span class="text-yellow">Belum dijawab</span>
                        @elseif($qtype === 1)
                            @if($isCorrect === true)
                                <span class="text-green">Benar Sempurna</span>
                            @elseif($aw > 0)
                                <span class="text-blue">Benar Sebagian ({{ $pp > 0 ? number_format(($aw / $pp) * 100, 0) : 0 }}%)</span>
                            @else
                                <span class="text-red">Salah</span>
                            @endif
                        @elseif(in_array($qtype, [0, 2]) && $isCorrect === true)
                            <span class="text-green">Benar</span>
                        @elseif(in_array($qtype, [0, 2]))
                            <span class="text-red">Salah</span>
                        @else
                            <span class="text-blue">Essay</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="text-align: center; color: #6b7280; padding: 14px;">Belum ada data jawaban.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
