<?php

namespace App\Support;

class OutboundMail
{
    public static function ensureConfigured(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        if (self::isReady()) {
            return;
        }

        abort(response()->json([
            'message' => 'Password reset email is not configured on the server.',
        ], 503));
    }

    public static function isReady(): bool
    {
        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');

        if ($from === '' || $from === 'hello@example.com') {
            return false;
        }

        return match ($mailer) {
            'resend' => filled(config('services.resend.key')),
            'smtp' => filled(config('mail.mailers.smtp.host'))
                && ! in_array((string) config('mail.mailers.smtp.host'), ['127.0.0.1', 'localhost'], true),
            'ses', 'postmark', 'sendmail' => true,
            default => false,
        };
    }
}
