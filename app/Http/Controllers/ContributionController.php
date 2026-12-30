<?php

namespace App\Http\Controllers;

use App\Support\Choices;
use App\Models\AuditEntry;
use App\Models\Contribution;
use App\Models\Notice;
use App\Models\Pledge;
use App\Models\User;
use App\Services\Accounts;
use App\Services\CallingGift;
use App\Services\Receipts;
use App\Services\StateBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContributionController extends Controller
{
    /** Confirmed, declined and voided contributions, newest first (treasurer and administrators). */
    public function index(Request $request, StateBuilder $state)
    {
        $request->validate(['fund' => 'nullable|integer', 'q' => 'nullable|string|max:80']);
        $rows = $this->within(Contribution::with('user'), $request, 'paid_on')->where('status', '!=', 'pending')
            ->when($request->fund, fn ($q, $id) => $q->where('fund_id', $id))
            ->when($request->q, function ($q, $text) {
                $like = '%'.mb_strtolower($text).'%';
                $q->where(fn ($q) => $q->whereRaw('lower(payer_name) like ?', [$like])->orWhereRaw('lower(reference) like ?', [$like])
                    ->orWhereRaw('lower(receipt_no) like ?', [$like])->orWhereHas('user', fn ($u) => $u->whereRaw('lower(name) like ?', [$like])));
            });
        $sum = (int) (clone $rows)->where('status', 'confirmed')->sum('amount');
        $page = $rows->orderByDesc('paid_on')->orderByDesc('id')->paginate(20);

        return ['rows' => $page->getCollection()->map(fn ($c) => $state->contribution($c, $request->user())), 'more' => $page->hasMorePages(), 'total' => $page->total(), 'sum' => $sum];
    }

    /** A member records money already sent; the treasurer confirms it. */
    public function store(Request $request)
    {
        // For a pledge the fund is the pledge's own, also when the fund has closed since: a promise may still be completed.
        $pledge = null;
        if ($request->filled('pledge_id')) {
            $request->validate(['pledge_id' => 'integer']);
            $pledge = Pledge::where('user_id', $request->user()->id)->where('cancelled', false)->findOrFail($request->pledge_id);
            abort_if($pledge->paid() >= $pledge->amount, 409, __('This pledge is already fulfilled.'));
            $request->merge(['fund_id' => $pledge->fund_id, 'purpose' => null]);
        }
        $data = $this->validated($request, true, $pledge !== null) + ['pledge_id' => $pledge?->id];
        if ($data['method'] !== 'Cash' && blank($data['reference'] ?? null)) {
            $this->refuse('reference', __('Add the transaction reference.'));
        }
        $this->checkCalling($data, $request->user());
        $row = Contribution::create($data + ['user_id' => $request->user()->id, 'status' => 'pending']);
        $this->tellOffice($row, $request->user()->name, $pledge ? 'for a pledge, to confirm' : 'to confirm', $pledge ? 'ni malipo ya ahadi, unasubiri kuthibitishwa' : 'unasubiri kuthibitishwa');

        return $this->done(__('Sent to the treasurer to confirm'));
    }

    /** The treasurer records money received directly, for a member or a guest. */
    public function record(Request $request, Receipts $receipts)
    {
        $data = $this->validated($request, false) + $request->validate(['user_id' => 'nullable|exists:users,id', 'payer_name' => 'nullable|required_without:user_id|string|max:120']);
        if (($data['user_id'] ?? null) == $request->user()->id) {
            $this->refuse('user_id', __('Someone else must confirm your own contribution.'));
        }
        $this->checkCalling($data, User::find($data['user_id'] ?? 0));
        $row = DB::transaction(fn () => Contribution::create($data + ['status' => 'confirmed', 'receipt_no' => $receipts->next(), 'handled_by' => $request->user()->id]));
        $this->tellCalling($row);
        $amount = 'TZS '.number_format($row->amount);
        Notice::send($row->user_id, "Your contribution of $amount was received, receipt {$row->receipt_no}", "Mchango wako wa $amount umepokelewa, risiti {$row->receipt_no}", 'my-contributions', 'contribution_answer');
        $this->tellOffice($row, $row->user?->name ?? $row->payer_name, 'recorded, receipt '.$row->receipt_no, 'umeandikwa, risiti '.$row->receipt_no);
        AuditEntry::record('Recorded contribution', $row->receipt_no.', TZS '.number_format($row->amount));

        return $this->done(__('Saved, receipt :no', ['no' => $row->receipt_no]));
    }

    public function confirm(Request $request, Contribution $contribution, Receipts $receipts)
    {
        $this->mayAnswer($request, $contribution);
        $data = $request->validate(['account_id' => 'nullable|integer']);
        // The treasurer looked at the payment, so may put right the account the member chose.
        $place = Accounts::place($data['account_id'] ?? $contribution->account_id, $contribution->method, false) ?? $this->refuse('account_id', __('Choose the account that received the money.'));
        DB::transaction(function () use ($contribution, $receipts, $request, $place) {
            $row = Contribution::lockForUpdate()->findOrFail($contribution->id);
            abort_unless($row->status === 'pending', 409, __('Already handled.'));
            $row->update($place + ['status' => 'confirmed', 'receipt_no' => $receipts->next(), 'handled_by' => $request->user()->id]);
            $contribution->setRawAttributes($row->getAttributes(), true);
        });
        [$en, $sw] = ['', ''];
        if ($pledge = $contribution->pledge) {
            $left = $pledge->amount - $pledge->paid();
            [$en, $sw] = $left > 0 ? ['. Left on your pledge: TZS '.number_format($left), '. Imebaki kwenye ahadi yako: TZS '.number_format($left)] : ['. Your pledge is fulfilled, thank you', '. Ahadi yako imekamilika, asante'];
        }
        Notice::send($contribution->user_id, 'Contribution of TZS '.number_format($contribution->amount).' confirmed, receipt '.$contribution->receipt_no.$en, 'Mchango wa TZS '.number_format($contribution->amount).' umethibitishwa, risiti '.$contribution->receipt_no.$sw, 'my-contributions', 'contribution_answer');
        $this->tellCalling($contribution);
        AuditEntry::record('Confirmed contribution', $contribution->receipt_no.', TZS '.number_format($contribution->amount));

        return $this->done(__('Confirmed, receipt :no', ['no' => $contribution->receipt_no]));
    }

    public function reject(Request $request, Contribution $contribution)
    {
        $this->mayAnswer($request, $contribution);
        $why = $request->validate(['reason' => 'required|string|max:300'])['reason'];
        abort_unless($contribution->status === 'pending', 409, __('Already handled.'));
        $contribution->update(['status' => 'rejected', 'declined_reason' => $why, 'handled_by' => auth()->id()]);
        $amount = 'TZS '.number_format($contribution->amount);
        Notice::send($contribution->user_id, "Your contribution of $amount was not confirmed: $why", "Mchango wako wa $amount haukuthibitishwa: $why", 'my-contributions', 'contribution_answer');
        AuditEntry::record('Declined contribution', 'TZS '.number_format($contribution->amount));

        return $this->done(__('Declined'));
    }

    /** Someone takes back their own contribution while it still waits. No money was counted yet, so only the history keeps it. */
    public function withdraw(Request $request, Contribution $contribution)
    {
        abort_unless($contribution->user_id === $request->user()->id, 403);
        abort_unless(Contribution::whereKey($contribution->id)->where('status', 'pending')->delete(), 409, __('Already handled.'));
        AuditEntry::record('Withdrew own waiting contribution', trim('TZS '.number_format($contribution->amount).', '.$contribution->method.' '.$contribution->reference));

        return $this->done(__('Removed'));
    }

    /** Never deleted: a mistake is voided and stays on record. */
    public function void(Contribution $contribution)
    {
        DB::transaction(function () use ($contribution) {
            $fund = $contribution->fund()->lockForUpdate()->first();
            $row = Contribution::lockForUpdate()->findOrFail($contribution->id);
            abort_unless($row->status === 'confirmed', 409, __('Already handled.'));
            abort_if($fund->balance() < $row->amount, 409, __('This money was already spent, so it cannot be voided.'));
            $row->update(['status' => 'voided', 'handled_by' => auth()->id()]);
        });
        $told = ['Contribution voided, receipt '.$contribution->receipt_no, 'Mchango umefutwa kwenye hesabu, risiti '.$contribution->receipt_no];
        Notice::send($contribution->user_id, ...[...$told, 'my-contributions', 'contribution_answer']);
        Notice::send(array_diff(User::office(null), [$contribution->user_id]), ...[...$told, 'finance', 'contribution_answer']);
        AuditEntry::record('Voided contribution', $contribution->receipt_no);

        return $this->done(__('Voided'));
    }

    /** Whoever handles the money, but never the giver. When the only one who handles it is the giver, an administrator answers. */
    private function mayAnswer(Request $request, Contribution $contribution): void
    {
        abort_if($contribution->user_id === $request->user()->id, 403, __('Someone else must confirm your own contribution.'));
        abort_unless($request->user()->mayConfirm($contribution), 403);
    }

    /** The one-time gift that opens the calling result: full amount, the chosen fund, and never twice. */
    private function checkCalling(array &$data, ?User $giver): void
    {
        if (($data['purpose'] ?? null) !== CallingGift::PURPOSE) {
            return;
        }
        $gift = app(CallingGift::class);
        if (! $giver) {
            $this->refuse('user_id', __('Choose the member this gift is from.'));
        }
        if ($gift->opened($giver) || $gift->given($giver, 'pending')) {
            $this->refuse('purpose', __('This gift was already given. It is needed only once.'));
        }
        if ($data['amount'] < $gift->amount()) {
            $this->refuse('amount', __('The gift is TZS :amount.', ['amount' => number_format($gift->amount())]));
        }
        $data['fund_id'] = $gift->setting()['fund_id'];
    }

    /** Administrators and whoever handles the money. */
    private function tellOffice(Contribution $c, ?string $from, string $en, string $sw): void
    {
        $what = 'TZS '.number_format($c->amount).', '.$from.' ('.trim($c->method.' '.$c->reference).')';
        Notice::send(User::office('finance_handle'), "New contribution: $what, $en", "Mchango mpya: $what, $sw", 'finance', 'contribution_new');
    }

    private function tellCalling(Contribution $c): void
    {
        if ($c->purpose === CallingGift::PURPOSE) {
            Notice::send($c->user_id, 'Thank you for your gift. Your calling result is open.', 'Asante kwa sadaka yako. Matokeo ya wito wako yamefunguliwa.', 'calling', 'calling');
        }
    }

    private function validated(Request $request, bool $giving, bool $closed = false): array
    {
        $data = $request->validate([
            'fund_id' => ['required', $closed ? Rule::exists('funds', 'id') : Rule::exists('funds', 'id')->where('is_open', true)], 'amount' => 'required|integer|min:100|max:10000000000',
            'account_id' => 'nullable|integer', 'method' => ['nullable', 'required_without:account_id', Rule::in(Choices::open('methods'))], 'reference' => 'nullable|string|max:60',
            'paid_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'purpose' => ['nullable', Rule::in([CallingGift::PURPOSE])],
        ]);
        $data = (Accounts::place($data['account_id'] ?? null, $data['method'] ?? null, $giving) ?? $this->refuse('account_id', $giving ? __('Choose the KDTC account you paid into.') : __('Choose the account that received the money.'))) + $data;
        $data['reference'] = filled($data['reference'] ?? null) ? mb_strtoupper(trim($data['reference'])) : null;
        if ($data['reference'] && Contribution::where('method', $data['method'])->where('reference', $data['reference'])->whereIn('status', ['pending', 'confirmed'])->exists()) {
            $this->refuse('reference', __('This transaction reference was already used.'));
        }

        return $data;
    }
}
