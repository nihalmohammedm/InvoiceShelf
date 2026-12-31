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
    public function stamp(string $signature, string $label): string
    {
        $font = resource_path('static/fonts/NotoSans-Regular.ttf');

        if (! function_exists('imagettftext') || ! is_file($font)) {
            return $signature;
        }

        $drawing = @imagecreatefromstring((string) base64_decode(substr($signature, strlen('data:image/png;base64,')), true));

        if ($drawing === false) {
            return $signature;
        }

        $sheet = imagecreatetruecolor(self::WIDTH, self::HEIGHT + self::STRIP);
        imagefill($sheet, 0, 0, (int) imagecolorallocate($sheet, 255, 255, 255));
        $this->place($drawing, $sheet);

        $box = (array) imagettfbbox(self::FONT_SIZE, 0, $font, $label);
        $size = min(self::FONT_SIZE, self::FONT_SIZE * (self::WIDTH - 20) / max(1, $box[2] - $box[0]));
        imagettftext($sheet, $size, 0, 10, self::HEIGHT + 42, (int) imagecolorallocate($sheet, 55, 65, 81), $font, $label);

        ob_start();
        $written = imagepng($sheet, null, 9);
        $png = (string) ob_get_clean();

        return $written && $png !== '' ? 'data:image/png;base64,'.base64_encode($png) : $signature;
    }

    /**
     * Keep the drawing's shape, never enlarged, against the left edge.
     */
    private function place(GdImage $drawing, GdImage $sheet): void
    {
        $scale = min(1, self::WIDTH / imagesx($drawing), self::HEIGHT / imagesy($drawing));

        imagecopyresampled(
            $sheet, $drawing, 0, 0, 0, 0,
            max(1, (int) round(imagesx($drawing) * $scale)), max(1, (int) round(imagesy($drawing) * $scale)),
            imagesx($drawing), imagesy($drawing),
        );
    }
}
