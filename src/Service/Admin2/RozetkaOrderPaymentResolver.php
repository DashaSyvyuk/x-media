<?php

namespace App\Service\Admin2;

/**
 * Rozetka payment is not mirrored into our DB.
 * Paid when the order is successfully completed, or the manager note contains «Оплачено».
 * Empty notes (and not completed) ⇒ unpaid / COD.
 */
final class RozetkaOrderPaymentResolver
{
    /** Successfully completed orders (API status_group). */
    private const STATUS_GROUP_SUCCESS = 2;

    /**
     * @param array<string, mixed> $apiOrder
     */
    public function isPaid(array $apiOrder): bool
    {
        if ((int) ($apiOrder['status_group'] ?? 0) === self::STATUS_GROUP_SUCCESS) {
            return true;
        }

        $notes = $this->managerNotesText($apiOrder);
        if ($notes === '') {
            return false;
        }

        return mb_stripos($notes, 'Оплачено') !== false;
    }

    /**
     * Current seller note plus history, one note per line (deduped).
     *
     * @param array<string, mixed> $apiOrder
     */
    public function managerNotesText(array $apiOrder): string
    {
        $parts = [];
        $seen = [];

        $append = static function (string $text) use (&$parts, &$seen): void {
            $text = trim($text);
            if ($text === '') {
                return;
            }
            $key = mb_strtolower($text);
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $parts[] = $text;
        };

        $append((string) ($apiOrder['current_seller_comment'] ?? ''));

        $history = $apiOrder['seller_comment'] ?? null;
        if (is_array($history)) {
            foreach ($history as $entry) {
                if (is_string($entry)) {
                    $append($entry);
                    continue;
                }

                if (! is_array($entry)) {
                    continue;
                }

                $append((string) ($entry['comment'] ?? $entry['text'] ?? ''));
            }
        }

        return implode("\n", $parts);
    }
}
