<?php

namespace App\Mail;

use App\Enums\UserRole;
use App\Services\Auth\AccountLinkService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

// Thư chứa liên kết đặt lại mật khẩu hoặc lời mời thiết lập mật khẩu. Gửi đồng bộ (không ShouldQueue), không chứa mật khẩu.
class AccountLinkMail extends Mailable
{
    public function __construct(public readonly string $purpose, public readonly string $url, public readonly UserRole $role) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("mail.account_link.{$this->purpose}.subject"));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.account-link', with: ['minutes' => AccountLinkService::minutes($this->purpose)]);
    }
}
