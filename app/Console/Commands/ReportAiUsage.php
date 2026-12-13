<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesEvaluationCsv;
use App\Models\AiLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('eval:ai-usage
    {--from= : Chỉ tính các lần gọi từ ngày này (YYYY-MM-DD)}
    {--input-price=0 : Giá USD cho 1 triệu token đầu vào (tra bảng giá Gemini lúc thử nghiệm)}
    {--output-price=0 : Giá USD cho 1 triệu token đầu ra}
    {--usd-rate=0 : Tỷ giá VNĐ/USD, để quy đổi chi phí (bỏ trống nếu không cần)}')]
#[Description('Tổng hợp thời gian xử lý, số token và chi phí ước tính của từng tác vụ AI từ bảng ai_logs')]
class ReportAiUsage extends Command
{
    use WritesEvaluationCsv;

    private const FEATURES = [
        'cv_match' => 'Phân tích mức phù hợp CV - tin',
        'cv_match_simple' => 'Chấm điểm CV (prompt đơn giản)',
        'interview_questions' => 'Soạn câu hỏi phỏng vấn',
        'interview_grading' => 'Chấm buổi phỏng vấn',
        'chat' => 'Trợ lý chat',
        'tts' => 'Đọc câu hỏi (giọng nói)',
    ];

    public function handle(): int
    {
        $inputPrice = (float) $this->option('input-price');
        $outputPrice = (float) $this->option('output-price');
        $usdRate = (float) $this->option('usd-rate');

        $logs = AiLog::query()
            ->when($this->option('from'), fn ($query, string $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->get();

        if ($logs->isEmpty()) {
            $this->warn('Chưa có dữ liệu trong ai_logs.');

            return self::SUCCESS;
        }

        $rows = $logs->groupBy('feature')->map(function ($group, string $feature) use ($inputPrice, $outputPrice, $usdRate): array {
            $succeeded = $group->where('succeeded', true);
            $input = $succeeded->avg('input_tokens');
            $output = $succeeded->avg('output_tokens');
            $cost = $input === null ? null : ($input * $inputPrice + $output * $outputPrice) / 1_000_000;

            return [
                self::FEATURES[$feature] ?? $feature,
                $group->count(),
                round($succeeded->count() / $group->count() * 100, 1).'%',
                $succeeded->isEmpty() ? '' : round($succeeded->avg('duration_ms') / 1000, 2),
                $succeeded->isEmpty() ? '' : round($succeeded->max('duration_ms') / 1000, 2),
                $input === null ? '' : (int) round($input),
                $output === null ? '' : (int) round($output),
                $cost === null ? '' : round($cost, 6),
                $cost === null || $usdRate <= 0 ? '' : round($cost * $usdRate, 1),
            ];
        })->values()->all();

        $header = ['Tác vụ', 'Số lần gọi', 'Tỷ lệ thành công', 'Thời gian TB (s)', 'Thời gian tối đa (s)', 'Token vào TB', 'Token ra TB', 'Chi phí/lần (USD)', 'Chi phí/lần (VNĐ)'];
        $this->table($header, $rows);

        if ($inputPrice <= 0 && $outputPrice <= 0) {
            $this->warn('Chưa nhập --input-price / --output-price nên cột chi phí bằng 0.');
        }

        $path = $this->evaluationPath('chi-phi-ai.csv');
        $this->writeCsv($path, $header, $rows);
        $this->info("Đã lưu: {$path}");

        return self::SUCCESS;
    }
}
