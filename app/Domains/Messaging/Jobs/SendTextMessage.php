<?php

namespace App\Domains\Messaging\Jobs;

use App\Domains\Messaging\Gateways\MessageGateway;
use App\Domains\Tickets\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Reprises limitées ; l'état de l'envoi reste dans le journal. */
class SendTextMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    /** @param  'sms'|'whatsapp'  $channel */
    public function __construct(public string $logId, public string $channel, public string $phone, public string $text) {}

    public function handle(MessageGateway $gateway): void
    {
        $gateway->send($this->channel, $this->phone, $this->text);
        NotificationLog::whereKey($this->logId)->update(['status' => 'sent', 'sent_at' => now()]);
    }

    public function failed(Throwable $exception): void
    {
        NotificationLog::whereKey($this->logId)->update(['status' => 'failed']);
    }
}
