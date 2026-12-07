<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure;

use Src\Shared\Domain\ValueObjects\CustomerNotice;

/** The title and the body of a notice, from lang/es. */
final readonly class NoticeText
{
    private function __construct(public string $title, public string $body, public ?string $url) {}

    /** @param array<string, string> $details */
    public static function of(CustomerNotice $notice, string $reference, array $details): self
    {
        $variables = $details + ['reference' => $reference];
        $bodyKey = $notice->value;
        $url = null;

        if ($notice === CustomerNotice::WaitlistOffer) {
            $variables['place'] = ($details['place'] ?? '') ?: (string) __('notices.place_pending', [], 'es');
            $variables['service'] = ($details['service'] ?? '') ?: (string) __('notices.service_unavailable', [], 'es');
            $variables['person'] = ($details['person'] ?? '') ?: (string) __('notices.person_unavailable', [], 'es');
            $url = rtrim(config()->string('archivum.web_origin'), '/').'/cuenta/lista-de-espera';
        } elseif (in_array($notice, [CustomerNotice::AppointmentReminderFirst, CustomerNotice::AppointmentReminderSecond], true)) {
            $variables['place'] = ($details['place'] ?? '') ?: (string) __('notices.place_pending', [], 'es');
            $variables['perfumes'] = ($details['perfumes'] ?? '') ?: (string) __('notices.perfumes_pending', [], 'es');
        } elseif ($notice === CustomerNotice::OrderReady) {
            $variables['balance'] = number_format((int) $details['balance'], 0, ',', '.');
        } elseif ($notice === CustomerNotice::PaymentSucceeded) {
            $variables['purpose'] = (string) __('notices.payment_purposes.'.$details['purpose'], [], 'es');
            $variables['payable_type'] = (string) __('notices.payment_payables.'.$details['payable_type'], [], 'es');
            $variables['amount_crc'] = number_format((int) $details['amount_crc'], 0, ',', '.');

            if (isset($details['amount_usd_cents'])) {
                $variables['amount_usd'] = number_format((int) $details['amount_usd_cents'] / 100, 2, ',', '.');
                $bodyKey = 'payment_succeeded_paypal';
            }
        }

        return new self(
            (string) __('notices.titles.'.$notice->value, $variables, 'es'),
            (string) __('notices.'.$bodyKey, $variables, 'es'),
            $url,
        );
    }
}
