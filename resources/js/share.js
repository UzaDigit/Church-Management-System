import { say } from './store';
import { t } from './i18n';
export const copy = async (words, note = null) => { try { await navigator.clipboard.writeText(words); say(note ?? t('Link copied', 'Link imenakiliwa')); } catch { say(words); } };
/** Hands a PDF to the phone's share sheet, where WhatsApp is chosen. Computers that cannot do this open the PDF instead. Returns true when it was shared. */
const ready = new Map();
export async function sharePdf(url, name, text) {
    const key = url + text; // the text holds the name, so a corrected name gets a new PDF
    try {
        if (!ready.has(key)) {
            const answer = await fetch(url, { credentials: 'same-origin' });
            if (!answer.ok) throw new Error();
            ready.set(key, new File([await answer.blob()], name, { type: 'application/pdf' }));
        }
    } catch { say(t('The PDF could not be opened. Try again.', 'PDF haikufunguka. Jaribu tena.')); return false; }
    const data = { files: [ready.get(key)], text };
    if (!navigator.canShare?.(data)) { say(t('This browser cannot share files. Download the PDF, then attach it in WhatsApp.', 'Kivinjari hiki hakiwezi kutuma faili. Pakua PDF, kisha uiambatishe kwenye WhatsApp.')); return false; }
    try { await navigator.share(data); return true; } catch (e) {
        // Phones allow sharing only just after a tap; on a slow network the PDF arrives too late, and is ready for the next tap.
        if (e.name === 'NotAllowedError') say(t('The PDF is ready. Tap again to send.', 'PDF iko tayari. Gusa tena utume.'));
        return false;
    }
}
