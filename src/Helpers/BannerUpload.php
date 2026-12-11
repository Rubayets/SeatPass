<?php

declare(strict_types=1);

namespace SeatPass\Helpers;

/**
 * Validates and stores optional event banner images (JPG/PNG, max 2 MB).
 */
final class BannerUpload
{
    private string $uploadDir;
    private int $maxBytes;

    /** @var array<string, string> */
    private array $allowedMimes;

    /**
     * @param array<string, mixed>|null $appConfig
     */
    public function __construct(?array $appConfig = null)
    {
        $config = $appConfig ?? (require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php');
        $this->uploadDir = (string) $config['upload_dir'];
        $this->maxBytes = (int) $config['max_banner_bytes'];
        $this->allowedMimes = (array) $config['allowed_banner_mimes'];
    }

    /**
     * Validates an uploaded file array from $_FILES['banner'] and moves it to uploads/.
     *
     * @param array<string, mixed>|null $file
     * @return array{ok: bool, filename: ?string, error: ?string}
     */
    public function handle(?array $file, bool $requireUploadedFile = true): array
    {
        if ($file === null || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'filename' => null, 'error' => null];
        }

        $errorCode = (int) $file['error'];
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'filename' => null, 'error' => 'Banner image must not exceed 2 MB.'];
        }
        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'filename' => null, 'error' => 'Banner upload failed. Please try again.'];
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $this->maxBytes) {
            return ['ok' => false, 'filename' => null, 'error' => 'Banner image must be between 1 byte and 2 MB.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return ['ok' => false, 'filename' => null, 'error' => 'Uploaded temporary file was not found.'];
        }
        if ($requireUploadedFile && !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'filename' => null, 'error' => 'Invalid file upload source.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if (!isset($this->allowedMimes[$mime])) {
            return ['ok' => false, 'filename' => null, 'error' => 'Only JPG and PNG images are allowed.'];
        }

        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0755, true) && !is_dir($this->uploadDir)) {
            return ['ok' => false, 'filename' => null, 'error' => 'Upload directory is not writable.'];
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $this->allowedMimes[$mime];
        $destination = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;

        $moved = $requireUploadedFile ? move_uploaded_file($tmpPath, $destination) : copy($tmpPath, $destination);
        if (!$moved) {
            return ['ok' => false, 'filename' => null, 'error' => 'Failed to save uploaded banner image.'];
        }

        return ['ok' => true, 'filename' => $filename, 'error' => null];
    }

    /**
     * Safely removes a previously uploaded banner file by basename.
     */
    public function delete(?string $filename): void
    {
        if ($filename === null || $filename === '') {
            return;
        }

        $safeName = basename($filename);
        $path = $this->uploadDir . DIRECTORY_SEPARATOR . $safeName;
        if (is_file($path)) {
            unlink($path);
        }
    }
}
