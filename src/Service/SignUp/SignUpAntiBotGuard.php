<?php

namespace App\Service\SignUp;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lightweight signup anti-bot checks (no external CAPTCHA).
 */
final class SignUpAntiBotGuard
{
    private const HONEYPOT_FIELD = 'website';

    private const MAX_NAME_WITHOUT_SPACE = 10;

    private const RATE_LIMIT_MAX = 5;

    private const RATE_LIMIT_TTL = 3600;

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function honeypotFieldName(): string
    {
        return self::HONEYPOT_FIELD;
    }

    /**
     * @return array{ok: true}|array{ok: false, error: string, silent: bool}
     */
    public function validate(Request $request): array
    {
        $honeypot = trim((string) $request->request->get(self::HONEYPOT_FIELD, ''));
        if ($honeypot !== '') {
            // Pretend success so bots stop retrying with tweaks.
            return ['ok' => false, 'error' => '', 'silent' => true];
        }

        if ($this->isRateLimited($request)) {
            return [
                'ok'     => false,
                'error'  => 'Забагато спроб реєстрації. Спробуйте пізніше.',
                'silent' => false,
            ];
        }

        $name = trim((string) $request->request->get('name', ''));
        $surname = trim((string) $request->request->get('surname', ''));
        $phone = trim((string) $request->request->get('phone', ''));
        $email = trim((string) $request->request->get('email', ''));
        $password = (string) $request->request->get('password', '');

        if ($name === '' || $email === '' || $password === '') {
            return [
                'ok'     => false,
                'error'  => 'Заповніть обовʼязкові поля.',
                'silent' => false,
            ];
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'ok'     => false,
                'error'  => 'Невалідний email.',
                'silent' => false,
            ];
        }

        if ($this->looksLikeBotName($name) || ($surname !== '' && $this->looksLikeBotName($surname))) {
            return [
                'ok'     => false,
                'error'  => 'Некоректне імʼя або прізвище.',
                'silent' => false,
            ];
        }

        if (! $this->isValidUaPhone($phone)) {
            return [
                'ok'     => false,
                'error'  => 'Некоректний номер телефону.',
                'silent' => false,
            ];
        }

        if (mb_strlen($password) < 6) {
            return [
                'ok'     => false,
                'error'  => 'Мінімальна довжина пароля 6 символів.',
                'silent' => false,
            ];
        }

        return ['ok' => true];
    }

    public function registerSuccessfulAttempt(Request $request): void
    {
        $key = $this->rateLimitKey($request);
        $item = $this->cache->getItem($key);
        $count = $item->isHit() ? (int) $item->get() : 0;
        $item->set($count + 1);
        $item->expiresAfter(self::RATE_LIMIT_TTL);
        $this->cache->save($item);
    }

    private function isRateLimited(Request $request): bool
    {
        $item = $this->cache->getItem($this->rateLimitKey($request));
        if (! $item->isHit()) {
            return false;
        }

        return (int) $item->get() >= self::RATE_LIMIT_MAX;
    }

    private function rateLimitKey(Request $request): string
    {
        $ip = $request->getClientIp() ?? 'unknown';

        return 'signup_rate_' . hash('sha256', $ip);
    }

    /**
     * Bot names are long random strings without spaces (e.g. UkHqImTaDQQCMkzVuS).
     */
    private function looksLikeBotName(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }

        // User rule: longer than 10 chars with no whitespace → reject.
        if (mb_strlen($value) > self::MAX_NAME_WITHOUT_SPACE && ! preg_match('/\s/u', $value)) {
            return true;
        }

        // Extra: long Latin-only gibberish without vowels (common for bots).
        if (
            mb_strlen($value) >= 8
            && preg_match('/^[A-Za-z]+$/u', $value) === 1
            && preg_match('/[aeiouyAEIOUY]/u', $value) !== 1
        ) {
            return true;
        }

        return false;
    }

    private function isValidUaPhone(string $phone): bool
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        // Mask format +38 (0XX) XXX-XX-XX → 380XXXXXXXXX (12 digits).
        if (preg_match('/^380\d{9}$/', $digits) === 1) {
            return true;
        }

        // Allow local 0XXXXXXXXX if somehow submitted without country code.
        return preg_match('/^0\d{9}$/', $digits) === 1;
    }
}
