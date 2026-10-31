<?php

namespace App\Notifications\QuoteManagement\Concerns;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Lang;

trait BuildsQuoteMailMessage
{
    /**
     * @param  array<string, mixed>  $viewData
     * @param  array<string, mixed>  $subjectParams
     */
    protected function quoteMailMessage(
        string $mailKey,
        string $locale,
        array $viewData,
        array $subjectParams,
        string $htmlView,
        string $plainView,
    ): MailMessage {
        $normalized = strtolower(trim($locale));
        $loc = in_array($normalized, ['en', 'vi'], true) ? $normalized : 'vi';
        $brandName = (string) config('mail.brand.name', 'Bateco');
        $systemKey = "mail.{$mailKey}.system";
        $systemName = Lang::has($systemKey, $loc)
            ? (string) __($systemKey, [], $loc)
            : (string) __('mail.common.system', [], $loc);

        $data = array_merge([
            'appName' => $brandName,
            'systemName' => $systemName,
            'brandName' => $brandName,
            'locale' => $loc,
        ], $viewData);

        $subject = __("mail.{$mailKey}.subject", array_merge(['brand' => $brandName], $subjectParams), $loc);

        return (new MailMessage)
            ->subject($subject)
            ->view($htmlView, $data)
            ->text($plainView, $data);
    }
}
