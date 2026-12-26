import { t } from './i18n';

export const ROLES = { member: () => t('Member', 'Mwanachama'), leader: () => t('Department leader', 'Kiongozi wa idara'), treasurer: () => t('Treasurer', 'Mhazini'), admin: () => t('Administrator', 'Msimamizi mkuu') };
export const POSITIONS = { member: () => t('Member', 'Mwanachama'), assistant: () => t('Assistant', 'Msaidizi'), leader: () => t('Leader', 'Kiongozi') };
export const CATEGORIES = { purpose: () => t('Purpose', 'Kusudi'), growth: () => t('Spiritual growth', 'Ukuaji wa kiroho'), family: () => t('Family', 'Familia'), healing: () => t('Healing', 'Uponyaji'), provision: () => t('Provision', 'Riziki'), salvation: () => t('Salvation', 'Wokovu') };
export const NAME_DISPLAY = { first: () => t('First name only', 'Jina la kwanza tu'), full: () => t('Full name', 'Jina kamili'), anonymous: () => t('Without my name', 'Bila jina langu') };
export const NATURES = { operations: () => t('Operations', 'Uendeshaji'), building: () => t('Building', 'Ujenzi'), event: () => t('Event', 'Tukio'), training: () => t('Training', 'Mafunzo'), outreach: () => t('Outreach', 'Huduma na vituo'), welfare: () => t('Welfare', 'Ustawi'), other: () => t('Other', 'Nyingine') };
export const CARE = { absent: () => t('Has been absent', 'Hajahudhuria'), new: () => t('New member', 'Mwanachama mpya'), visit: () => t('Visit', 'Kutembelewa'), encourage: () => t('Encouragement', 'Kutiwa moyo'), other: () => t('Other', 'Nyingine') };
export const CONDITIONS = { good: () => t('Good', 'Nzuri'), repair: () => t('Needs repair', 'Inahitaji matengenezo'), broken: () => t('Broken', 'Imeharibika') };
export const KINDS = { video: () => t('Video', 'Video'), audio: () => t('Audio', 'Sauti'), document: () => t('Document', 'Hati'), book: () => t('Book', 'Kitabu'), link: () => t('Link', 'Kiungo') };
export const STATUS = {
    pending: ['b-wait', () => t('Waiting', 'Inasubiri')], confirmed: ['b-ok', () => t('Confirmed', 'Imethibitishwa')], rejected: ['b-no', () => t('Not approved', 'Haijakubaliwa')], voided: ['b-no', () => t('Voided', 'Imebatilishwa')],
    requested: ['b-wait', () => t('Waiting for approval', 'Inasubiri idhini')], approved: ['b-ok', () => t('Approved', 'Imekubaliwa')], paid: ['b-ok', () => t('Paid', 'Imelipwa')],
    active: ['b-ok', () => t('Active', 'Hai')], suspended: ['b-no', () => t('Suspended', 'Amesimamishwa')],
};
export const REGIONS = ['Arusha', 'Dar es Salaam', 'Dodoma', 'Geita', 'Iringa', 'Kagera', 'Katavi', 'Kigoma', 'Kilimanjaro', 'Lindi', 'Manyara', 'Mara', 'Mbeya', 'Morogoro', 'Mtwara', 'Mwanza', 'Njombe', 'Pwani', 'Rukwa', 'Ruvuma', 'Shinyanga', 'Simiyu', 'Singida', 'Songwe', 'Tabora', 'Tanga', 'Zanzibar', 'Nje ya Tanzania'];
export const options = (map) => Object.entries(map).map(([value, label]) => ({ value, label: label() }));
