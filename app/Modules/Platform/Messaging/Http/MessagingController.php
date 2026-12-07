<?php

namespace App\Modules\Platform\Messaging\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Messaging\GuardedMessaging;
use App\Modules\Platform\Messaging\Models\MessageOptOut;
use App\Modules\Platform\Messaging\Models\MessageTemplate;
use App\Modules\Platform\Messaging\Models\OutboundMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S6-A2 Templates, the delivery log and opt-outs: the back office and the person's own settings. */
class MessagingController extends Controller
{
    public function admin(Request $request): Response
    {
        Gate::authorize('admin');
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['templates', 'log', 'opt-outs'])], 'channel' => ['nullable', Rule::in(['whatsapp', 'sms', 'email'])],
            'status' => ['nullable', Rule::in(OutboundMessage::STATUSES)], 'q' => ['nullable', 'string', 'max:40'],
        ]);
        $tab = $filters['tab'] ?? 'templates';

        return Inertia::render('admin/messaging', [
            'tab' => $tab,
            'filters' => (object) array_filter($filters, fn ($v): bool => filled($v)),
            'driver' => config('integrations.whatsapp.driver'),
            'requiresApproval' => GuardedMessaging::requiresApproval(),
            'templates' => MessageTemplate::orderBy('name')->get()->map(fn (MessageTemplate $t): array => [
                'id' => $t->id, 'name' => $t->name, 'category' => $t->category, 'language' => $t->language, 'body' => $t->body,
                'params' => $t->params, 'status' => $t->status, 'metaId' => $t->meta_id, 'note' => $t->status_note,
            ]),
            'statuses' => MessageTemplate::STATUSES,
            'categories' => MessageTemplate::CATEGORIES,
            'log' => $tab !== 'log' ? null : OutboundMessage::query()
                ->when($filters['channel'] ?? null, fn ($q, $c) => $q->where('channel', $c))
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['q'] ?? null, fn ($q, $t) => $q->where('to', 'like', '%'.str_replace(['%', '_'], '', (string) $t).'%'))
                ->latest('id')->paginate(50)->withQueryString()
                ->through(fn (OutboundMessage $m): array => [
                    'id' => $m->id, 'channel' => $m->channel, 'to' => $m->to, 'template' => $m->template, 'body' => mb_substr($m->body, 0, 160),
                    'status' => $m->status, 'reason' => $m->reason, 'at' => $m->created_at->format('j M H:i'),
                ]),
            'counts' => OutboundMessage::where('created_at', '>=', now()->subDays(7))->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'optOuts' => $tab !== 'opt-outs' ? null : MessageOptOut::query()
                ->when($filters['channel'] ?? null, fn ($q, $c) => $q->where('channel', $c))
                ->latest('opted_out_at')->paginate(50)->withQueryString()
                ->through(fn (MessageOptOut $o): array => ['id' => $o->id, 'channel' => $o->channel, 'address' => $o->address, 'source' => $o->source, 'at' => $o->opted_out_at->format('j M Y H:i')]),
        ]);
    }

    public function updateTemplate(Request $request, MessageTemplate $template): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1024'], 'category' => ['required', Rule::in(array_keys(MessageTemplate::CATEGORIES))],
            'language' => ['required', 'string', 'max:10'], 'status' => ['required', Rule::in(array_keys(MessageTemplate::STATUSES))],
            'meta_id' => ['nullable', 'string', 'max:60'], 'status_note' => ['nullable', 'string', 'max:255'],
        ]);
        // Every parameter must stay in the body, or Meta rejects the message.
        foreach (array_keys($template->params) as $i) {
            if (! str_contains($data['body'], '{{'.($i + 1).'}}')) {
                return back()->withErrors(['body' => 'Keep {{'.($i + 1).'}} in the text ('.$template->params[$i].').']);
            }
        }
        $before = $template->only(['body', 'status']);
        // A changed body needs Meta's approval again.
        if ($data['body'] !== $template->body && $data['status'] === 'approved') {
            $data['status'] = 'draft';
        }
        $template->update($data);
        app(RecordAuditEvent::class)->handle('messaging.template_updated', $template, $before, $template->only(['body', 'status']));

        return back()->with('status', 'template-saved');
    }

    /** The person's own opt-outs, from notification settings. */
    public function updateOptOuts(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['whatsapp' => ['required', 'boolean'], 'sms' => ['required', 'boolean'], 'email' => ['required', 'boolean']]);
        foreach ($data as $channel => $allowed) {
            $address = $channel === 'email' ? $user->email : $user->mobile;
            if ($address === null || $address === '') {
                continue;
            }
            $allowed ? MessageOptOut::remove($channel, $address) : MessageOptOut::add($channel, $address, 'settings');
        }

        return back()->with('status', 'opt-outs-saved');
    }

    /** One-click email unsubscribe from the link in every notification email. */
    public function unsubscribeEmail(User $user): Response
    {
        MessageOptOut::add('email', $user->email, 'link');

        return Inertia::render('unsubscribed', ['email' => $user->email]);
    }

    /** @return array{whatsapp: bool, sms: bool, email: bool} */
    public static function allowed(User $user): array
    {
        return [
            'whatsapp' => $user->mobile === null || ! MessageOptOut::isOptedOut('whatsapp', $user->mobile),
            'sms' => $user->mobile === null || ! MessageOptOut::isOptedOut('sms', $user->mobile),
            'email' => ! MessageOptOut::isOptedOut('email', $user->email),
        ];
    }
}
