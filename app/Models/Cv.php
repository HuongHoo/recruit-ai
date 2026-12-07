<?php

namespace App\Models;

use App\Enums\CvType;
use App\Support\PrivateMedia;
use Database\Factories\CvFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A CV is either built online from a template (rendered live from the owner's profile)
 * or an uploaded PDF/Word file stored on the private "local" disk.
 */
#[Fillable(['title', 'template', 'accent_color', 'objective'])]
class Cv extends Model
{
    /** @use HasFactory<CvFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::deleted(function (Cv $cv): void {
            if ($cv->file_path) {
                Storage::disk('local')->delete($cv->file_path);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => CvType::class,
            'is_default' => 'boolean',
            'file_size' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOnline(): bool
    {
        return $this->type === CvType::Online;
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function templateName(): ?string
    {
        return config("recruitment.cv.templates.{$this->template}.name");
    }

    public function fileSizeLabel(): string
    {
        return $this->file_size ? number_format($this->file_size / 1024, 0, ',', '.').' KB' : '';
    }

    public static function ensureUnderLimit(User $user, string $errorKey = 'file'): void
    {
        $max = config('recruitment.cv.max_per_user');

        if ($user->cvs()->count() >= $max) {
            throw ValidationException::withMessages([$errorKey => "Bạn chỉ có thể lưu tối đa {$max} CV. Hãy xóa bớt CV cũ."]);
        }
    }

    /**
     * Persists an uploaded PDF/Word file onto the private local disk.
     *
     * TODO(security): Integrate antivirus scanning and PDF/Office CDR sanitization before permanent storage.
     */
    public static function storeUpload(User $user, UploadedFile $file, ?string $title = null, string $errorKey = 'file'): self
    {
        self::ensureUnderLimit($user, $errorKey);

        $cv = new self([
            'title' => $title ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
        ]);
        $cv->type = CvType::Upload;
        $cv->file_path = $file->store("cvs/{$user->id}", 'local');
        $cv->original_name = $file->getClientOriginalName();
        $cv->mime_type = $file->getMimeType();
        $cv->file_size = $file->getSize();
        $cv->is_default = ! $user->cvs()->exists();
        $cv->user()->associate($user);
        $cv->save();

        return $cv;
    }

    public function toResponse(?string $backUrl = null): View|BinaryFileResponse
    {
        if (! $this->isOnline()) {
            return PrivateMedia::stream($this->file_path, $this->mime_type)
                ->setContentDisposition(
                    $this->isPdf() ? 'inline' : 'attachment',
                    (string) $this->original_name,
                    $this->asciiFallbackFilename(),
                );
        }

        $user = $this->user;

        return view('candidate.cvs.show', array_filter([
            'cv' => $this,
            'user' => $user,
            'profile' => $user->profile(),
            'educations' => $user->educations()->get(),
            'experiences' => $user->experiences()->get(),
            'backUrl' => $backUrl,
        ], fn ($value) => $value !== null));
    }

    public function toDownloadResponse(): BinaryFileResponse
    {
        return PrivateMedia::stream($this->file_path, $this->mime_type)
            ->setContentDisposition('attachment', (string) $this->original_name, $this->asciiFallbackFilename());
    }

    private function asciiFallbackFilename(): string
    {
        $ext = strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION));

        return $ext !== '' ? "cv.{$ext}" : 'cv.pdf';
    }
}
