<?php

namespace App\Modules\Caixa\Services;

use App\Models\CompanyProfile;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Installment;
use App\People\PeopleService;
use App\Support\Money;
use App\Support\QrCode;
use Illuminate\Support\Str;

/**
 * The Pix of an installment and the "Cobrar pelo WhatsApp" message (free: a wa.me link the person taps, nothing is
 * sent by itself). In the message, {nome} / {name} / {nombre} becomes the customer's first name, {empresa} /
 * {company} the company's name, {valor} / {amount} / {monto} the amount, {vencimento} / {due} / {vencimiento} the
 * due day, {parcela} / {installment} / {cuota} which installment it is and {pix} the Pix "copy and paste" code.
 */
class CaixaMessages
{
    /** The Pix "copy and paste" code of an open installment (null without the company's Pix key). */
    public function pix(Installment $installment): ?string
    {
        $installment->loadMissing('receivable');

        if ($installment->paid_on !== null) {
            return null;
        }

        return CaixaSetting::current()->pixPayload($installment->amount_cents, 'CX'.$installment->receivable->number.'P'.$installment->number);
    }

    /** The QR of the Pix (SVG), or null. */
    public function pixQr(Installment $installment): ?string
    {
        $payload = $this->pix($installment);

        return $payload === null ? null : QrCode::svg($payload, 200);
    }

    /** The wa.me link with the reminder, or null when the customer has no phone. */
    public function whatsapp(Installment $installment): ?string
    {
        $installment->loadMissing('receivable.customer');
        $phone = $installment->receivable->customer?->phone;

        if (blank($phone)) {
            return null;
        }

        return PeopleService::whatsappUrl($phone, $this->text($installment));
    }

    public function text(Installment $installment): string
    {
        $installment->loadMissing('receivable.customer');
        $first = Str::before(trim((string) $installment->receivable->customer?->name), ' ');
        $company = CompanyProfile::current()->name();
        $amount = Money::format($installment->amount_cents);
        $due = $installment->due_on->translatedFormat(__('app.date_format'));
        $label = $installment->label();
        $pix = $this->pix($installment);
        $pixText = $pix === null ? '' : "\n\n".__('caixa.messages.pix_line')."\n".$pix."\n";

        $text = strtr(CaixaSetting::current()->chargeMessage(), [
            '{nome}' => $first, '{name}' => $first, '{nombre}' => $first,
            '{empresa}' => $company, '{company}' => $company,
            '{valor}' => $amount, '{amount}' => $amount, '{monto}' => $amount,
            '{vencimento}' => $due, '{due}' => $due, '{vencimiento}' => $due,
            '{parcela}' => $label, '{installment}' => $label, '{cuota}' => $label,
            '{pix}' => $pixText,
        ]);

        // A message of the company's own without {pix}: the code goes at the end.
        if ($pix !== null && ! str_contains($text, $pix)) {
            $text = rtrim($text).$pixText;
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
