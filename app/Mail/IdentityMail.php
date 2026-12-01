<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class IdentityMail extends Mailable
{
    public function __construct(public string $actionUrl, public string $actionTitle) {}
    public function build(): static
    {
        return $this->subject('ACERCA · '.$this->actionTitle)->view('identity.mail');
    }
}
