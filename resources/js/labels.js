import { t } from './i18n';
import { store } from './store';

/** Lists the administrator may change in System setup (App\\Support\\Choices). word: how a key is shown; choices: what may be chosen now, with the one a record already has. */
const rows = (list) => store.state?.public?.choices?.[list] ?? [];
/** The main centre, where everything is held that names no other. */
export const HQ = 'KDTC HQ, Sinza Bamaga';
export const word = (list, key) => { const x = rows(list).find((i) => i.key === key); return x ? t(x.en, x.sw) : key ?? ''; };
export const choices = (list, also = null) => rows(list).filter((i) => !i.off || i.key === also).map((i) => ({ value: i.key, label: t(i.en, i.sw) }));
/** Numbers KDTC works by (App\\Support\\Operating). */
export const rule = (key) => store.state?.public?.rules?.[key];

export const ROLES = { member: () => t('Member', 'Mwanachama'), leader: () => t('Department leader', 'Kiongozi wa idara'), treasurer: () => t('Treasurer', 'Mhazini'), admin: () => t('Administrator', 'Msimamizi mkuu') };
export const POSITIONS = { member: () => t('Member', 'Mwanachama'), assistant: () => t('Assistant', 'Msaidizi'), leader: () => t('Leader', 'Kiongozi') };
export const NAME_DISPLAY = { first: () => t('First name only', 'Jina la kwanza tu'), full: () => t('Full name', 'Jina kamili'), anonymous: () => t('Without my name', 'Bila jina langu') };
export const KINDS = { video: () => t('Video', 'Video'), audio: () => t('Audio', 'Sauti'), document: () => t('Document', 'Hati'), book: () => t('Book', 'Kitabu'), link: () => t('Link', 'Kiungo') };
export const STATUS = {
    pending: ['b-wait', () => t('Waiting', 'Inasubiri')], confirmed: ['b-ok', () => t('Confirmed', 'Imethibitishwa')], rejected: ['b-no', () => t('Not approved', 'Haijakubaliwa')], voided: ['b-no', () => t('Voided', 'Imebatilishwa')],
    requested: ['b-wait', () => t('Waiting for approval', 'Inasubiri idhini')], approved: ['b-ok', () => t('Approved', 'Imekubaliwa')], paid: ['b-ok', () => t('Paid', 'Imelipwa')],
    active: ['b-ok', () => t('Active', 'Hai')], suspended: ['b-no', () => t('Suspended', 'Amesimamishwa')], inactive: ['b-plain', () => t('Deactivated', 'Imezimwa')], declined: ['b-no', () => t('Not accepted', 'Hakukubaliwa')],
};
export const REGIONS = ['Arusha', 'Dar es Salaam', 'Dodoma', 'Geita', 'Iringa', 'Kagera', 'Katavi', 'Kigoma', 'Kilimanjaro', 'Lindi', 'Manyara', 'Mara', 'Mbeya', 'Morogoro', 'Mtwara', 'Mwanza', 'Njombe', 'Pwani', 'Rukwa', 'Ruvuma', 'Shinyanga', 'Simiyu', 'Singida', 'Songwe', 'Tabora', 'Tanga', 'Kaskazini Unguja', 'Kusini Unguja', 'Mjini Magharibi', 'Kaskazini Pemba', 'Kusini Pemba', 'Nje ya Tanzania'];
export const options = (map) => Object.entries(map).map(([value, label]) => ({ value, label: label() }));
export const WAYS = { person: () => t('Face to face', 'Ana kwa ana'), phone: () => t('By phone', 'Kwa simu'), online: () => t('Online', 'Mtandaoni') };
export const MENTOR_ENDS = { grown: () => t('Has grown and can disciple others', 'Amekomaa, anaweza kulea wengine'), changed: () => t('Given to another mentor', 'Amepewa mlezi mwingine'), moved: () => t('Moved or left', 'Amehama au ameondoka'), stopped: () => t('Stopped', 'Wamesitisha') };
export const STEPS = { joined: () => t('Joined KDTC', 'Amejiunga KDTC'), attending: () => t(`Attends regularly (${rule('steady_sessions')} sessions or more in 90 days)`, `Anahudhuria mara kwa mara (vipindi ${rule('steady_sessions')} au zaidi ndani ya siku 90)`), learning: () => t('Began the ten weeks', 'Ameanza wiki kumi'), completed: () => t(`Graduated (${rule('graduate_weeks')} classes or more)`, `Amehitimu (madarasa ${rule('graduate_weeks')} au zaidi)`), serving: () => t('Serves in a department', 'Anahudumu kwenye idara'), discipling: () => t('Helps others grow', 'Anawasaidia wengine kukua') };
export const GROWTH = { word: () => t('The Word', 'Neno'), prayer: () => t('Prayer', 'Maombi'), fellowship: () => t('Fellowship', 'Ushirika'), character: () => t('Character', 'Tabia'), relationships: () => t('Family and relationships', 'Familia na mahusiano'), service: () => t('Service', 'Huduma'), witness: () => t('Witness', 'Kushuhudia'), purpose: () => t('Purpose', 'Kusudi') };
export const TOPICS = { join: () => t('Joining KDTC', 'Kujiunga na KDTC'), password: () => t('Login and password', 'Kuingia na nenosiri'), giving: () => t('Contributions', 'Michango na sadaka'), classes: () => t('Classes and certificates', 'Madarasa na vyeti'), prayer: () => t('Prayer and counsel', 'Maombi na ushauri'), partners: () => t('Partners and training requests', 'Washirika na maombi ya mafunzo'), other: () => t('Something else', 'Jambo lingine') };
export const TEAMS = { leadership: () => t('Leadership', 'Uongozi'), management: () => t('Management', 'Menejimenti') };
/** What the leader of a department writes about; the keys are in DepartmentReport::FIELDS. */
export const DEPARTMENT = () => [['work', t('Work done', 'Kazi zilizofanyika')], ['achievements', t('Achievements', 'Mafanikio')], ['challenges', t('Challenges', 'Changamoto')], ['plans', t('Plans for the next period', 'Mipango ya kipindi kijacho')], ['needs', t('What the department needs', 'Mahitaji ya idara')]];
/** The salvation report: how a follow-up ended, and what the figures of App\Services\SalvationReport are called. */
export const RESULTS = { saved: () => t('Received Jesus', 'Amempokea Yesu'), already: () => t('Was already saved', 'Alikuwa ameokoka tayari'), talking: () => t('Still thinking', 'Bado anatafakari'), declined: () => t('Does not want to go on', 'Hataki kuendelea'), unreached: () => t('Could not be reached', 'Hakupatikana'), none: () => t('Not recorded', 'Hayakurekodiwa') };
export const TIMES = { any: () => t('Any time', 'Muda wowote'), chosen: () => t('Choose the day, date and time', 'Chagua siku, tarehe na saa'), morning: () => t('Morning', 'Asubuhi'), afternoon: () => t('Afternoon', 'Mchana'), evening: () => t('Evening', 'Jioni') };
export const STANDING = { saved: () => t('Saved', 'Wameokoka'), ready: () => t('Ready to be saved', 'Wako tayari kuokoka'), talk: () => t('Want to talk first', 'Wanataka kuzungumza kwanza'), not_yet: () => t('Not yet', 'Bado'), unknown: () => t('Have not answered', 'Hawajajibu') };
