<?php
/**
 * Curated placeholder photography for products without a seller upload.
 * Each source is free to use under the Unsplash License.
 */
if (!function_exists('cosplayPlaceholderImage')) {
    function cosplayPlaceholderImage(?string $image, int $seed = 0): string {
        if ($image && !str_contains($image, 'picsum.photos')) {
            return $image;
        }

        $photos = [
            'https://images.unsplash.com/photo-1680965422752-eae810e8e1e6?auto=format&fit=crop&w=900&q=85',
            'https://images.unsplash.com/photo-1756565717914-2d3730b83484?auto=format&fit=crop&w=900&q=85',
            'https://images.unsplash.com/photo-1779204854919-e6988a3f4e45?auto=format&fit=crop&w=900&q=85',
            'https://images.unsplash.com/photo-1772535900391-b248abea9222?auto=format&fit=crop&w=900&q=85',
            'https://images.unsplash.com/flagged/photo-1569517282304-d1e2baf737e4?auto=format&fit=crop&w=900&q=85',
        ];

        return $photos[abs($seed) % count($photos)];
    }
}
