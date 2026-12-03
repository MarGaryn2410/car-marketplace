@php
    $status = session('status');
    $message = session('success_message') ?? match ($status) {
        'profile-updated' => 'Your profile has been updated.',
        'password-updated' => 'Your password has been changed successfully.',
        'verification-link-sent' => 'A new verification link has been sent to your email address.',
        'deletion-email-sent' => 'A confirmation link has been sent to your email address. It expires in 30 minutes. Your account has not been deleted.',
        default => $status,
    };
@endphp

@if(is_string($message) && $message !== '')
    <x-success-notification :message="$message" />
@endif
