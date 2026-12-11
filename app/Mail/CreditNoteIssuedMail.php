<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CreditNoteIssuedMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $partnerName;
    public string $creditNoteNo;
    public string $amountFormatted;
    public string $orderNo;
    public string $creditNoteLink;
    public bool $walletCredited;

    public function __construct(
        string $partnerName,
        string $creditNoteNo,
        float|string $amount,
        string $orderNo,
        string $creditNoteLink = '',
        bool $walletCredited = false
    ) {
        $this->partnerName = $partnerName !== '' ? $partnerName : 'Customer';
        $this->creditNoteNo = $creditNoteNo;
        $this->amountFormatted = number_format((float) $amount, 2, '.', ',');
        $this->orderNo = $orderNo;
        $this->creditNoteLink = trim($creditNoteLink);
        $this->walletCredited = $walletCredited;
    }

    public function build()
    {
        return $this->subject('Credit note ' . ($this->creditNoteNo !== '' ? $this->creditNoteNo . ' ' : '') . 'issued — Tizzy Group')
            ->view('emails.credit_note_issued');
    }
}
