<?php
require_once __DIR__ . '/db.php';

if (!function_exists('uploadPublicImage')) {
    function uploadPublicImage(array $file, string $bucket): string {
        $allowed_buckets = ['products', 'stores', 'avatars'];
        if (!in_array($bucket, $allowed_buckets, true)) {
            throw new RuntimeException('Invalid image destination.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Choose an image file to upload.');
        }
        if ((int)($file['size'] ?? 0) < 1 || (int)$file['size'] > 5 * 1024 * 1024) {
            throw new RuntimeException('Images must be 5 MB or smaller.');
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('The image upload could not be verified.');
        }

        $image_info = @getimagesize($file['tmp_name']);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$image_info || !isset($extensions[$mime]) || ($image_info['mime'] ?? '') !== $mime) {
            throw new RuntimeException('Use a valid JPG, PNG, or WebP image.');
        }

        $directory = __DIR__ . '/../uploads/images/' . $bucket;
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Image storage is unavailable. Please try again.');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
            throw new RuntimeException('The image could not be saved. Please try again.');
        }

        return url('/uploads/images/' . $bucket . '/' . $filename);
    }
}

if (!function_exists('deleteUploadedImage')) {
    function deleteUploadedImage(?string $image_url): void {
        if (!$image_url) return;
        $path = parse_url($image_url, PHP_URL_PATH);
        if (!$path) return;
        $path = rawurldecode($path);
        if (!preg_match('#/uploads/images/(products|stores|avatars)/([a-f0-9]{32}\.(?:jpg|png|webp))$#', $path, $match)) return;
        $file = __DIR__ . '/../uploads/images/' . $match[1] . '/' . $match[2];
        if (is_file($file)) @unlink($file);
    }
}
