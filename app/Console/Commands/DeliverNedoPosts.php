<?php

namespace App\Console\Commands;

use App\Models\NedoDelivery;
use App\Services\NedoBuffer;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('nedo:deliver')]
class DeliverNedoPosts extends Command
{
    public function handle(NedoBuffer $buffer): void
    {
        NedoDelivery::where('status', 'preparing')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'detail' => 'Preparation interrupted before sending.']);
        NedoDelivery::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'unconfirmed', 'detail' => 'Confirm the outcome in Buffer before retrying.']);
        NedoDelivery::where('status', 'cancelling')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'cancel_unconfirmed', 'detail' => 'Check the cancellation in Buffer.']);
        foreach (NedoDelivery::where('status', 'queued')->oldest('id')->limit(20)->get() as $row) {
            $buffer->deliver($row);
        }
        foreach (NedoDelivery::where('status', 'accepted')->where('next_check_at', '<=', now())->orderBy('next_check_at')->limit(20)->get() as $row) {
            try {
                $buffer->refresh($row);
            } catch (\Throwable) {
                NedoDelivery::whereKey($row)->where('status', 'accepted')->update(['next_check_at' => now()->addMinutes(15), 'detail' => 'Status check unavailable.']);
            }
        }
    }
}
