<?php

namespace App\Http\Controllers;

use App\Documents\CertificatePdf;
use App\Models\AuditEntry;
use App\Models\Certificate;
use App\Models\Setting;
use App\Services\Certificates;
use App\Services\Emails;
use App\Services\Mailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/** Certificates of the journey and of every other class. They are made by themselves on graduation; administrators send them. */
class CertificateController extends Controller
{
    public function __construct(private Certificates $certificates, private Mailer $mailer) {}

    public function index()
    {
        $year = now()->year;

        return [
            'rows' => Certificate::valid()->with('user:id,email,phone')->latest('awarded_on')->latest('id')->get()->map(fn (Certificate $c) => $c->present() + [
                'email' => $c->user->email, 'phone' => $c->user->phone, 'emailed' => $c->emailed_at?->toDateString(), 'whatsapp' => $c->whatsapp_at?->toDateString()]),
            'year' => $year, 'last' => $this->certificates->last($year), 'signed' => CertificatePdf::design() !== file_get_contents(resource_path('certificate/template.jpg')),
            'mail' => $this->mailer->shown(),
            'samples' => collect(config('certificates'))->keys()->map(fn ($key) => $this->sample($key)->present()),
        ];
    }

/** A certificate of nobody, to show how the one of each class looks. It is never saved. */
    private function sample(?string $design = null): Certificate
    {
        $design = config("certificates.$design") ? $design : 'journey';
        $class = config("series.classes.$design") ?? ['name' => 'Jina la darasa', 'name_en' => 'The Name of the Class'];

        return new Certificate(['name' => 'Neema Mfano', 'number' => Certificates::number(now()->year, 'MFANO', config("certificates.$design.code")), 'awarded_on' => now()->toDateString(), 'token' => 'mfano',
            'design' => $design, 'course' => $class['name'], 'course_en' => $class['name_en'], 'attended' => '10 weeks']);
    }

    /** Corrects the name as printed. */
    public function update(Request $request, Certificate $certificate)
    {
        $certificate->update($request->validate(['name' => 'required|string|max:120']));
        AuditEntry::record('Changed certificate name', $certificate->number.', '.$certificate->name);

        return $this->done(__('Saved'));
    }

    public function start(Request $request)
    {
        $year = now()->year;
        $last = $request->validate(['last' => 'required|integer|min:0|max:99999'])['last'];
        $used = (int) Certificate::where('number', 'like', "KDTC/$year/PDJ/%")->get('number')->max(fn ($c) => (int) substr($c->number, strrpos($c->number, '/') + 1));
        if ($last < $used) {
            $this->refuse('last', __('Number :n was already given. Write that or a higher one.', ['n' => $used]));
        }
        $this->certificates->startAfter($year, $last);
        AuditEntry::record('Set certificate numbers', "$year: $last");

        return $this->done(__('Saved'));
    }

    public function mail(Request $request)
    {
        $data = $request->validate(['way' => 'required|in:smtp,brevo', 'key' => 'nullable|string|max:300', 'from' => 'required|email|max:190', 'name' => 'required|string|max:80',
            'host' => ['nullable', 'required_if:way,smtp', 'string', 'max:190', 'regex:/^[a-z0-9.-]+$/i'], 'port' => 'nullable|required_if:way,smtp|integer|in:25,465,587,2525', 'user' => 'nullable|string|max:190']);
        $before = $this->mailer->setting();
        // A saved password goes only to the server it was saved for.
        $old = $before['way'] === $data['way'] && ($data['way'] === 'brevo' || $before['host'] === ($data['host'] ?? null)) ? $before['key'] : null;
        if (! $old && blank($data['key'] ?? null)) {
            $this->refuse('key', $data['way'] === 'smtp' ? __('Enter the password.') : __('Paste the API key.'));
        }
        Setting::updateOrCreate(['key' => 'mail'], ['value' => ['key' => filled($data['key'] ?? null) ? Crypt::encryptString(trim($data['key'])) : $old] + $data]);
        AuditEntry::record('Set up email', $data['from']);

        return $this->done(__('Saved'));
    }

    public function email(Request $request, CertificatePdf $pdf, Certificate $certificate)
    {
        abort_if($certificate->revoked_at, 409, __('This certificate is not valid now.'));
        abort_unless($this->mailer->ready(), 409, __('Set up the email service first.'));
        abort_unless($certificate->user->email, 409, __('This member has no email.'));
        $problem = $this->mailer->send($certificate->user->email, $certificate->name, 'Cheti chako cha KDTC / Your KDTC certificate', view('emails.certificate', ['c' => $certificate])->render(),
            $pdf->make($certificate), $certificate->fileName());
        abort_if($problem !== null, 502, (string) $problem);
        $certificate->update(['emailed_at' => now()]);
        app(Emails::class)->certificateSent($certificate->user);
        AuditEntry::record('Emailed certificate', $certificate->number.', '.$certificate->name);

        return ['message' => __('Sent to :to', ['to' => $certificate->user->email])];
    }

    /** Sends the example to the administrator's own address, to see that email works. */
    public function test(Request $request, CertificatePdf $pdf)
    {
        abort_unless($this->mailer->ready(), 409, __('Set up the email service first.'));
        $to = $request->user()->email;
        abort_unless($to, 409, __('Add your own email in My profile first.'));
        $x = $this->sample();
        $problem = $this->mailer->send($to, $request->user()->name, 'Mfano wa cheti cha KDTC', view('emails.certificate', ['c' => $x])->render(), $pdf->make($x, true), 'KDTC-cheti-mfano.pdf');
        abort_if($problem !== null, 502, (string) $problem);

        return ['message' => __('Sent to :to', ['to' => $to])];
    }

    /** WhatsApp opens on the administrator's phone; here we only remember that it was used. */
    public function whatsapp(Certificate $certificate)
    {
        $certificate->update(['whatsapp_at' => now()]);

        return ['saved' => true];
    }

    // ---------- Files ----------

    public function file(Request $request, CertificatePdf $pdf, Certificate $certificate)
    {
        $me = $request->user();
        abort_unless($certificate->revoked_at === null && ($me->id === $certificate->user_id || $me->managesClasses()), 404);

        return $this->pdf($pdf->make($certificate), $certificate->fileName());
    }

    public function sampleFile(Request $request, CertificatePdf $pdf)
    {
        $x = $this->sample((string) $request->query('d'));

        return $this->pdf($pdf->make($x, true), 'KDTC-cheti-mfano.pdf');
    }

    /** The empty design for the preview on the screen. It carries signatures, so only those who may see a certificate get it. */
    public function design(Request $request)
    {
        $me = $request->user();
        $design = config('certificates.'.$request->query('d', 'journey')) ? $request->query('d', 'journey') : abort(404);
        abort_unless($me->managesClasses() || Certificate::valid()->where('user_id', $me->id)->where('design', $design)->exists(), 404);

        return response(CertificatePdf::design($design), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** The address sent by email and WhatsApp. It also shows anyone who holds the link that the certificate is real. */
    public function show(string $token)
    {
        $certificate = Certificate::where('token', $token)->firstOrFail();

        return response()->view('certificate', ['c' => $certificate])->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'no-referrer');
    }

    /** The example of that address. Anyone may open it, so it has no signatures. */
    public function sampleShow(Request $request)
    {
        return response()->view('certificate', ['c' => $this->sample((string) $request->query('d'))])->header('X-Robots-Tag', 'noindex');
    }

    public function sampleShared(Request $request, CertificatePdf $pdf)
    {
        $x = $this->sample((string) $request->query('d'));

        return $this->pdf($pdf->make($x, true, false), 'KDTC-cheti-mfano.pdf')->header('X-Robots-Tag', 'noindex');
    }

    public function shared(CertificatePdf $pdf, string $token)
    {
        $certificate = Certificate::valid()->where('token', $token)->firstOrFail();

        return $this->pdf($pdf->make($certificate), $certificate->fileName())->header('X-Robots-Tag', 'noindex');
    }

    private function pdf(string $file, string $name)
    {
        return response($file, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"$name\"", 'Cache-Control' => 'private, no-store']);
    }
}
