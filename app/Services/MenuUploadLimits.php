<?php

namespace App\Services;

class MenuUploadLimits
{
    public const MAX_IMAGE_BYTES = 10 * 1024 * 1024;
    public const MAX_PDF_BYTES = 25 * 1024 * 1024;
    public const MAX_PDF_PAGES = 20;
    public const MAX_IMAGE_PAGES = 40;

    public function imageBytes(): int
    {
        return min(self::MAX_IMAGE_BYTES, $this->requestBytes());
    }

    public function pdfBytes(): int
    {
        $memory = $this->iniBytes(ini_get('memory_limit'));
        $memoryBudget = $memory > 0 ? max(0, $memory - memory_get_usage(true) - 48 * 1024 * 1024) : self::MAX_PDF_BYTES;
        $parserBudget = $memoryBudget > 0 ? (int) floor($memoryBudget / 2) : 0;

        return min(self::MAX_PDF_BYTES, $this->requestBytes(), $parserBudget ?: self::MAX_PDF_BYTES);
    }

    public function requestBytes(): int
    {
        $upload = $this->iniBytes(ini_get('upload_max_filesize'));
        $post = $this->iniBytes(ini_get('post_max_size'));
        $postBudget = $post > 0 ? max(0, $post - 256 * 1024) : PHP_INT_MAX;
        $uploadBudget = $upload > 0 ? $upload : PHP_INT_MAX;

        return (int) min($uploadBudget, $postBudget, PHP_INT_MAX);
    }

    private function iniBytes(string|false $value): int
    {
        if (! is_string($value) || trim($value) === '') {
            return 0;
        }

        return function_exists('ini_parse_quantity')
            ? max(0, (int) ini_parse_quantity($value))
            : max(0, (int) $value);
    }
}
