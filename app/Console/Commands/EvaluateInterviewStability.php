<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesEvaluationCsv;
use App\Models\JobPost;
use App\Models\MockInterview;
use App\Services\AiServiceException;
use App\Services\MockInterviewCoach;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('eval:interview-stability
    {file : CSV có các cột stt, job_id, cau_hoi, cau_tra_loi}
    {--times=5 : Số lần chấm lại mỗi câu trả lời}
    {--language=vi : Ngôn ngữ phỏng vấn}
    {--delay=4 : Số giây nghỉ giữa hai lần gọi API}')]
#[Description('Chấm lại cùng một câu trả lời phỏng vấn nhiều lần để đo độ ổn định của điểm')]
class EvaluateInterviewStability extends Command
{
    use WritesEvaluationCsv;

    public function handle(MockInterviewCoach $coach): int
    {
        $rows = $this->readCsv((string) $this->argument('file'));

        if ($rows === [] || ! isset($rows[0]['stt'], $rows[0]['job_id'], $rows[0]['cau_hoi'], $rows[0]['cau_tra_loi'])) {
            $this->error('File trống hoặc thiếu cột (cần: stt, job_id, cau_hoi, cau_tra_loi).');

            return self::INVALID;
        }

        $times = max(2, (int) $this->option('times'));
        $delay = max(0, (int) $this->option('delay'));
        $jobs = JobPost::query()->whereIn('id', array_column($rows, 'job_id'))->get()->keyBy('id');
        $raw = [];
        $summary = [];
        $bar = $this->output->createProgressBar(count($rows) * $times);

        foreach ($rows as $row) {
            $job = $jobs[(int) $row['job_id']] ?? null;

            if ($job === null) {
                $this->warn("Bỏ qua câu {$row['stt']}: không có tin #{$row['job_id']}.");
                $bar->advance($times);

                continue;
            }

            // Never saved: grading only needs the question, the answer and the job.
            $interview = new MockInterview([
                'language' => $this->option('language'),
                'questions' => [['question' => $row['cau_hoi'], 'focus' => 'Câu hỏi đánh giá']],
                'answers' => [$row['cau_tra_loi']],
            ]);
            $interview->setRelation('jobPost', $job);
            $scores = [];

            for ($attempt = 1; $attempt <= $times; $attempt++) {
                if ($raw !== [] && $delay > 0) {
                    sleep($delay);
                }

                try {
                    [, $feedback] = $coach->grade($interview);
                    $scores[] = $feedback['items'][0]['score'];
                    $raw[] = [$row['stt'], $attempt, $feedback['items'][0]['score'], ''];
                } catch (AiServiceException $exception) {
                    $raw[] = [$row['stt'], $attempt, '', $exception->getMessage()];
                }

                $bar->advance();
            }

            if (count($scores) >= 2) {
                $summary[] = [$row['stt'], count($scores), ...$this->stats($scores)];
            }
        }

        $bar->finish();
        $this->newLine(2);

        if ($summary !== []) {
            $summary[] = ['Trung bình', '',
                round(array_sum(array_column($summary, 2)) / count($summary), 2),
                round(array_sum(array_column($summary, 3)) / count($summary), 2),
                round(array_sum(array_column($summary, 4)) / count($summary), 2),
            ];
        }

        $folder = $this->evaluationPath('on-dinh-phong-van');
        $this->writeCsv($folder.DIRECTORY_SEPARATOR.'diem_tung_lan.csv', ['stt', 'lan', 'diem', 'loi'], $raw);
        $this->writeCsv($folder.DIRECTORY_SEPARATOR.'tong_hop.csv', ['cau_tra_loi', 'so_lan', 'diem_tb', 'do_lech_chuan', 'khoang_chenh'], $summary);

        $this->table(['Câu trả lời', 'Số lần', 'Điểm TB (0-10)', 'Độ lệch chuẩn', 'Khoảng chênh'], $summary);
        $this->info("Kết quả: {$folder}");

        return self::SUCCESS;
    }

    /**
     * Mean, sample standard deviation (n - 1) and range.
     *
     * @param  array<int, int>  $scores
     * @return array{0: float, 1: float, 2: int}
     */
    private function stats(array $scores): array
    {
        $count = count($scores);
        $mean = array_sum($scores) / $count;
        $variance = array_sum(array_map(fn (int $score): float => ($score - $mean) ** 2, $scores)) / ($count - 1);

        return [round($mean, 2), round(sqrt($variance), 2), max($scores) - min($scores)];
    }
}
