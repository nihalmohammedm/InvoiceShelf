<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Models\Agreement;
use Carbon\CarbonInterface;
use GdImage;

/**
 * The date and time of signing, written under the drawn signature as part of
 * the picture. The moment is the server's, in the company's time zone, never
 * the signer's own clock.
 */
class SignatureStamp
{
    private const WIDTH = 720;

    private const HEIGHT = 240;

    private const STRIP = 60;

    private const FONT_SIZE = 30;

    /**
     * When the agreement was signed, as it is shown everywhere.
     */
    public static function signedAt(Agreement $agreement): ?string
    {
        return $agreement->signed_at === null ? null : self::label($agreement->signed_at, $agreement->company_id);
    }

    /**
     * The company's date format, the time to the second and the offset from
     * GMT. Month names are left in English: the font has no glyphs for every
     * language.
     */
    public static function label(CarbonInterface $moment, int $companyId): string
    {
        $format = CompanySetting::getSetting('carbon_date_format', $companyId) ?: 'Y-m-d';

        $local = $moment->copy()->setTimezone(CompanySetting::timeZone($companyId));

        return $local->format($format.' H:i:s').' (GMT'.$local->format('P').')';
    }

    /**
     * The signature with the label below it. The drawing comes back as it was
     * when the server cannot edit images; the time is still on the agreement.
     *
     * @param  string  $signature  a PNG data URL already checked by the SignatureImage rule
     */
    public function stamp(string $signature, string $label, bool $enlarge = false): string
    {
        $font = resource_path('static/fonts/NotoSans-Regular.ttf');

        if (! function_exists('imagettftext') || ! is_file($font)) {
            return $signature;
        }

        // Any picture the server can read: the drawn signature is always a PNG,
        // the company's own stamp may be a JPEG or another type.
        $encoded = preg_match('#^data:image/[a-z0-9.+-]+;base64,(.+)$#is', $signature, $parts) === 1 ? $parts[1] : '';
        $drawing = $encoded === '' ? false : @imagecreatefromstring((string) base64_decode($encoded, true));

        if ($drawing === false) {
            return $signature;
        }

        $sheet = imagecreatetruecolor(self::WIDTH, self::HEIGHT + self::STRIP);
        imagefill($sheet, 0, 0, (int) imagecolorallocate($sheet, 255, 255, 255));
        $this->place($drawing, $sheet, $enlarge);

        $box = (array) imagettfbbox(self::FONT_SIZE, 0, $font, $label);
        $size = min(self::FONT_SIZE, self::FONT_SIZE * (self::WIDTH - 20) / max(1, $box[2] - $box[0]));
        imagettftext($sheet, $size, 0, 10, self::HEIGHT + 42, (int) imagecolorallocate($sheet, 55, 65, 81), $font, $label);

        ob_start();
        $written = imagepng($sheet, null, 9);
        $png = (string) ob_get_clean();

        return $written && $png !== '' ? 'data:image/png;base64,'.base64_encode($png) : $signature;
    }

    /**
     * The company's own signature or stamp with the time the agreement was
     * made written under it, the same way the client's signature carries the
     * time it was signed. A small picture is enlarged to fill the space.
     */
    public function stampCompany(string $image, Agreement $agreement): string
    {
        return $this->stamp($image, self::label($agreement->created_at ?? now(), $agreement->company_id), true);
    }

    /**
     * Keep the drawing's shape against the left edge: never enlarged, unless
     * asked to fill the space.
     */
    private function place(GdImage $drawing, GdImage $sheet, bool $enlarge = false): void
    {
        $limit = min(self::WIDTH / imagesx($drawing), self::HEIGHT / imagesy($drawing));
        $scale = $enlarge ? $limit : min(1, $limit);

        imagecopyresampled(
            $sheet, $drawing, 0, 0, 0, 0,
            max(1, (int) round(imagesx($drawing) * $scale)), max(1, (int) round(imagesy($drawing) * $scale)),
            imagesx($drawing), imagesy($drawing),
        );
    }
}
