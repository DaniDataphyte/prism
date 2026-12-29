<?php

namespace App\Services;

use App\Models\NedoDelivery;
use App\Models\NedoSubmission;
use App\Models\Project;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NedoBuffer
{
    private function client(): PendingRequest
    {
        if (blank(config('buffer.key')) || blank(config('buffer.organization'))) {
            throw new RuntimeException('Buffer credentials are not configured.');
        }

        return Http::withToken(config('buffer.key'))->withoutRedirecting()->acceptJson()->timeout(30);
    }

    private function graphql(string $query, array $variables): array
    {
        $response = $this->client()->post('https://api.buffer.com', ['query' => $query, 'variables' => $variables])->throw()->json();
        if (isset($response['errors']) || ! is_array($response['data'] ?? null)) {
            throw new RuntimeException('Buffer did not confirm the request.');
        }

        return $response['data'];
    }

    public function channels(): array
    {
        if (blank(config('buffer.key')) || blank(config('buffer.organization')) || empty(config('buffer.channels'))) {
            return [];
        }
        $data = $this->graphql('query($org: OrganizationId!) { channels(input:{organizationId:$org}) { id name displayName service } }', ['org' => config('buffer.organization')]);
        $allowed = config('buffer.channels');

        return collect($data['channels'])->filter(fn ($ch) => in_array($ch['id'], $allowed, true))->mapWithKeys(fn ($ch) => [$ch['id'] => ($ch['displayName'] ?: $ch['name']).' · '.$ch['service']])->all();
    }

    public function deliver(NedoDelivery $delivery): void
    {
        if (! NedoDelivery::whereKey($delivery)->where('status', 'queued')->update(['status' => 'preparing'])) {
            return;
        }
        if (! in_array($delivery->channel_id, config('buffer.channels'), true)) {
            $delivery->update(['status' => 'failed', 'detail' => 'This channel is no longer approved for NEDO distribution.']);

            return;
        }
        $post = $delivery->post;
        try {
            if (! $post->published_at || ! Project::whereKey($post->project_id)->where('slug', NedoSubmission::PROJECT)->exists()) {
                throw new RuntimeException('Only published posts can be sent.');
            }
            $input = ['channelId' => $delivery->channel_id, 'text' => $post->format === 'text' ? $post->headline."\n\n".$post->caption : $post->caption, 'schedulingType' => 'automatic', 'mode' => 'shareNow'];
            if ($post->format === 'card') {
                $bytes = base64_decode($post->card_png, true);
                $response = $this->client()->withHeaders(['Tus-Resumable' => '1.0.0', 'Upload-Length' => (string) strlen($bytes), 'Upload-Metadata' => 'filename '.base64_encode('nedo-'.$post->id.'.png').',organizationId '.base64_encode(config('buffer.organization'))])
                    ->withBody($bytes, 'application/offset+octet-stream')->post('https://uploads.buffer.com/uploads')->throw()->json();
                if (blank($response['id'] ?? null) || ($response['status'] ?? null) !== 'ready') {
                    throw new RuntimeException('Buffer did not accept the image.');
                }
                $input['assets'] = [['image' => ['id' => $response['id'], 'metadata' => ['altText' => $post->alt_text]]]];
            }
            $delivery->update(['status' => 'sending']);
            $data = $this->graphql('mutation($input: CreatePostInput!) { createPost(input:$input) { ... on PostActionSuccess { post { id status } } ... on MutationError { message } } }', ['input' => $input]);
            $result = $data['createPost'];
            if (isset($result['message'])) {
                $delivery->update(['status' => 'failed', 'detail' => mb_substr($result['message'], 0, 500)]);

                return;
            }
            if (empty($result['post']['id'])) {
                throw new RuntimeException('Buffer did not return a post reference.');
            }
            $this->recordStatus($delivery, $result['post']);
        } catch (\Throwable $e) {
            $ambiguous = $delivery->fresh()->status === 'sending';
            $delivery->update(['status' => $ambiguous ? 'unconfirmed' : 'failed', 'detail' => $ambiguous ? 'Check Buffer for this post before resending.' : 'Buffer preparation failed. Check account access and card upload.']);
        }
    }

    public function cancel(NedoDelivery $delivery): void
    {
        $query = NedoDelivery::whereKey($delivery)->where('status', $delivery->status);
        if (! $delivery->external_id && in_array($delivery->status, ['queued', 'failed'], true)) {
            $query->whereNull('external_id')->update(['status' => 'cancelled', 'detail' => null]);

            return;
        }
        if (! $delivery->canCancelRemotely() || ! $query->update(['status' => 'cancelling'])) {
            return;
        }

        try {
            $post = $this->remotePost($delivery);
            if (! in_array('deletePost', $post['allowedActions'] ?? [], true) || ($post['status'] ?? null) === 'sent') {
                $this->recordStatus($delivery, $post, 'cancelling');

                return;
            }
            $result = $this->graphql('mutation($input: DeletePostInput!) { deletePost(input:$input) { ... on DeletePostSuccess { id } ... on MutationError { message } } }', ['input' => ['id' => $delivery->external_id]]);
            if (($result['deletePost']['id'] ?? null) !== $delivery->external_id) {
                throw new RuntimeException('Cancellation was not confirmed.');
            }
            $delivery->update(['status' => 'cancelled', 'remote_status' => 'deleted', 'detail' => null, 'next_check_at' => null]);
        } catch (\Throwable) {
            $delivery->update(['status' => 'cancel_unconfirmed', 'detail' => 'Check this post in Buffer. Cancellation has not been confirmed.']);
        }
    }

    private function remotePost(NedoDelivery $delivery): array
    {
        $data = $this->graphql('query($id: PostId!) { post(input:{id:$id}) { ... on Post { id status allowedActions } } }', ['id' => $delivery->external_id]);
        if (($data['post']['id'] ?? null) !== $delivery->external_id || empty($data['post']['status'])) {
            throw new RuntimeException('Buffer could not confirm the current post.');
        }

        return $data['post'];
    }

    public function refresh(NedoDelivery $delivery): void
    {
        $this->recordStatus($delivery, $this->remotePost($delivery), 'accepted');
    }

    private function recordStatus(NedoDelivery $delivery, array $post, string $expected = 'sending'): void
    {
        NedoDelivery::whereKey($delivery)->where('status', $expected)->update(['external_id' => $post['id'], 'remote_status' => $post['status'], 'status' => match ($post['status']) {
            'sent' => 'sent','error' => 'failed',default => 'accepted'
        }, 'next_check_at' => now()->addMinutes(5), 'detail' => null]);
    }
}
