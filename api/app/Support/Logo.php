<?php

namespace App\Support;

/** Small logo images kept in the database as data URLs. Only real PNG, JPEG or WebP pictures are accepted (no SVG). */
class Logo
{
    private const MAX_CHARS = 450000; // about 330 KB of image
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpeg', 'image/webp' => 'webp'];

    /** Returns a clean data URL, null to remove the logo. Aborts with 422 when the picture is not acceptable. */
    public static function clean(?string $input): ?string
    {
        if ($input === null || trim($input) === '') {
            return null;
        }
        abort_if(strlen($input) > self::MAX_CHARS, 422, 'The logo is too big. Choose a smaller picture.');
        abort_unless(preg_match('#^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$#D', $input, $m), 422, 'The logo must be a PNG, JPG or WebP picture.');
        $bytes = base64_decode($m[2], true);
        abort_if($bytes === false, 422, 'The logo file is damaged.');
        $info = @getimagesizefromstring($bytes);
        abort_unless($info && ($info['mime'] ?? '') === $m[1] && $info[0] <= 2000 && $info[1] <= 2000, 422, 'The logo must be a real picture, at most 2000 pixels wide.');

        return $input;
    }

    /** @return array{0:string,1:string}|null [mime, bytes] */
    public static function decode(?string $dataUrl): ?array
    {
        if (! $dataUrl || ! preg_match('#^data:(image/[a-z]+);base64,(.+)$#D', $dataUrl, $m)) {
            return null;
        }
        $bytes = base64_decode($m[2], true);

        return $bytes === false ? null : [$m[1], $bytes];
    }

    public static function response(?string $dataUrl)
    {
        $logo = self::decode($dataUrl);
        abort_unless($logo, 404);

        return response($logo[1], 200, [
            'Content-Type' => $logo[0],
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
