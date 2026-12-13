<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesEvaluationCsv;
use App\Models\Cv;
use App\Models\CvMatchAnalysis;
use App\Models\JobPost;
use App\Models\User;
use App\Services\AiServiceException;
use App\Services\CvContent;
use App\Services\CvMatchAnalyzer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Signature('eval:cv-match
    {--jobs= : ID các tin tuyển dụng, cách nhau bằng dấu phẩy}
    {--cvs= : ID các CV, cách nhau bằng dấu phẩy}
    {--candidate= : Email tài khoản ứng viên chứa bộ CV đánh giá (lấy tất cả CV của tài khoản)}
    {--prompt=full : full (prompt đang dùng thật) hoặc simple (chỉ hỏi điểm)}
    {--model= : Chỉ dùng model này, không chuyển sang model dự phòng}
    {--name= : Tên thư mục kết quả trong storage/app/danh-gia}
    {--delay=4 : Số giây nghỉ giữa hai lần gọi API, tránh vượt giới hạn gói miễn phí}')]
#[Description('Chấm điểm hàng loạt các cặp CV - tin tuyển dụng và xuất CSV cho chương đánh giá')]
class EvaluateCvMatching extends Command
{
    use WritesEvaluationCsv;

    public function handle(CvMatchAnalyzer $analyzer, CvContent $content): int
    {
        $prompt = (string) $this->option('prompt');

        if (! in_array($prompt, [CvMatchAnalyzer::PROMPT_FULL, CvMatchAnalyzer::PROMPT_SIMPLE], true)) {
            $this->error('--prompt chỉ nhận full hoặc simple.');

            return self::INVALID;
        }

        $model = $this->option('model');

        if (filled($model)) {
            config(['services.gemini.model' => $model, 'services.gemini.fallback_models' => '']);
        }

        $jobs = JobPost::query()->whereIn('id', $this->ids('jobs'))->orderBy('id')->get();
        $cvs = $this->cvs()->filter(function (Cv $cv) use ($analyzer): bool {
            if (! $analyzer->supports($cv)) {
                $this->warn("Bỏ qua CV #{$cv->id} ({$cv->title}): AI chỉ đọc CV trực tuyến hoặc PDF.");

                return false;
            }

            return true;
        })->values();

        if ($jobs->isEmpty() || $cvs->isEmpty()) {
            $this->error('Cần ít nhất một tin (--jobs) và một CV (--cvs hoặc --candidate).');

            return self::INVALID;
        }

        // The production setup reads and writes cv_match_analyses; other setups only score, so stored results stay untouched.
        $usesStoredAnalyses = $prompt === CvMatchAnalyzer::PROMPT_FULL && blank($model);
        $name = $this->option('name') ?: Str::slug($prompt.'-'.($model ?: 'mac-dinh'));
        $folder = $this->evaluationPath($name);

        $this->writeInputs($folder, $jobs, $cvs, $content);
        $scorePath = $folder.DIRECTORY_SEPARATOR.'diem_he_thong.csv';
        $done = $this->keepFinishedRows($scorePath);

        $pairs = $jobs->crossJoin($cvs)->reject(fn (array $pair): bool => isset($done[$pair[0]->id.'-'.$pair[1]->id]));
        $this->info("Cấu hình: prompt={$prompt}, model=".($model ?: 'mặc định + dự phòng').". Còn {$pairs->count()} cặp cần chấm (đã có ".count($done).').');

        $delay = max(0, (int) $this->option('delay'));
        $failed = 0;
        $bar = $this->output->createProgressBar($pairs->count());

        foreach ($pairs->values() as $index => [$job, $cv]) {
            if ($index > 0 && $delay > 0) {
                sleep($delay);
            }

            try {
                if ($usesStoredAnalyses) {
                    $analysis = $analyzer->analyze($cv, $job);
                    $row = [$job->id, $cv->id, $analysis->score, $analysis->model, ''];
                } else {
                    $result = $analyzer->score($cv, $job, $prompt);
                    $row = [$job->id, $cv->id, $result['score'], config('services.gemini.model'), ''];
                }
            } catch (AiServiceException $exception) {
                $failed++;
                $row = [$job->id, $cv->id, '', '', $exception->getMessage()];
            }

            $this->appendCsv($scorePath, $row);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        if ($usesStoredAnalyses) {
            $this->writeRequirementReview($folder, $jobs, $cvs);
        }

        $this->info("Kết quả: {$folder}");

        if ($failed > 0) {
            $this->warn("{$failed} cặp bị lỗi (xem cột loi). Chạy lại đúng lệnh này để chấm tiếp các cặp còn thiếu.");
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, int>
     */
    private function ids(string $option): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->option($option)))));
    }

    /**
     * @return Collection<int, Cv>
     */
    private function cvs(): Collection
    {
        $query = Cv::query()->with('user')->orderBy('id');

        if (filled($this->option('candidate'))) {
            $user = User::query()->where('email', $this->option('candidate'))->first();

            return $user ? $query->where('user_id', $user->id)->get() : collect();
        }

        return $query->whereIn('id', $this->ids('cvs'))->get();
    }

    /**
     * Jobs and CVs as text, for the keyword baseline and for labelling by the human raters.
     *
     * @param  Collection<int, JobPost>  $jobs
     * @param  Collection<int, Cv>  $cvs
     */
    private function writeInputs(string $folder, Collection $jobs, Collection $cvs, CvContent $content): void
    {
        $this->writeCsv($folder.DIRECTORY_SEPARATOR.'tin.csv', ['job_id', 'tieu_de', 'nganh', 'noi_dung'],
            $jobs->map(fn (JobPost $job): array => [$job->id, $job->title, $job->category, $content->jobText($job)]));

        $this->writeCsv($folder.DIRECTORY_SEPARATOR.'cv.csv', ['cv_id', 'tieu_de', 'loai', 'duong_dan_file', 'noi_dung'],
            $cvs->map(fn (Cv $cv): array => $cv->isOnline()
                ? [$cv->id, $cv->title, 'online', '', $content->onlineText($cv)]
                : [$cv->id, $cv->title, 'pdf', Storage::disk('local')->path($cv->file_path), '']));
    }

    /**
     * Rewrites the score file with only the successful rows so a re-run scores just the missing pairs.
     *
     * @return array<string, true> keys "jobId-cvId" already scored
     */
    private function keepFinishedRows(string $path): array
    {
        $finished = array_filter($this->readCsv($path), fn (array $row): bool => $row['diem'] !== '' && $row['loi'] === '');

        $this->writeCsv($path, ['job_id', 'cv_id', 'diem', 'model', 'loi'],
            array_map(fn (array $row): array => array_values($row), $finished));

        return collect($finished)->mapWithKeys(fn (array $row): array => [$row['job_id'].'-'.$row['cv_id'] => true])->all();
    }

    /**
     * One row per requirement the AI checked, with an empty "dung" column for the reader to fill in (1 = correct, 0 = wrong).
     *
     * @param  Collection<int, JobPost>  $jobs
     * @param  Collection<int, Cv>  $cvs
     */
    private function writeRequirementReview(string $folder, Collection $jobs, Collection $cvs): void
    {
        $path = $folder.DIRECTORY_SEPARATOR.'yeu_cau.csv';

        if (is_file($path)) {
            $this->warn('Đã có yeu_cau.csv (có thể bạn đã điền cột "dung"), không ghi đè. Xóa file nếu muốn xuất lại.');

            return;
        }

        $cvTypes = $cvs->mapWithKeys(fn (Cv $cv): array => [$cv->id => $cv->isOnline() ? 'online' : 'pdf']);
        $analyses = CvMatchAnalysis::query()
            ->whereIn('job_post_id', $jobs->pluck('id'))
            ->whereIn('cv_id', $cvs->pluck('id'))
            ->orderBy('job_post_id')->orderBy('cv_id')
            ->get();

        $rows = $analyses->flatMap(fn (CvMatchAnalysis $analysis): array => array_map(fn (array $requirement): array => [
            $analysis->job_post_id,
            $analysis->cv_id,
            $cvTypes[$analysis->cv_id],
            $requirement['requirement'],
            $requirement['status'],
            $requirement['evidence'],
            '',
        ], $analysis->requirements));

        $this->writeCsv($path, ['job_id', 'cv_id', 'loai_cv', 'yeu_cau', 'trang_thai', 'bang_chung', 'dung'], $rows);
    }
}
