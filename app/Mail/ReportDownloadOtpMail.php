<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ReportDownloadOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $otp;
    public string $partnerName;
    public int $expiryMinutes;

    public function __construct(string $otp, string $partnerName = 'there', int $expiryMinutes = 5)
    {
        $this->otp = $otp;
        $this->partnerName = $partnerName;
        $this->expiryMinutes = $expiryMinutes;
    }

    public function build()
    {
        return $this->subject('Your One-Time Code - Tizzy Cloud')
            ->view('emails.user_otp')
            ->with([
                'name'          => $this->partnerName ?: 'there',
                'otp'           => $this->otp,
                'expiryMinutes' => $this->expiryMinutes,
                'authContext'   => 'report download', 
            ]);
    }
}