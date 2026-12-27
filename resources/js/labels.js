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
export const STEPS = { joined: () => t('Joined KDTC', 'Amejiunga KDTC'), attending: () => t('Attends regularly (4 sessions or more in 90 days)', 'Anahudhuria mara kwa mara (vipindi 4 au zaidi ndani ya siku 90)'), learning: () => t('Began the ten weeks', 'Ameanza wiki kumi'), completed: () => t('Graduated (7 classes or more)', 'Amehitimu (madarasa 7 au zaidi)'), serving: () => t('Serves in a department', 'Anahudumu kwenye idara'), discipling: () => t('Helps others grow', 'Anawasaidia wengine kukua') };
export const GROWTH = { word: () => t('The Word', 'Neno'), prayer: () => t('Prayer', 'Maombi'), fellowship: () => t('Fellowship', 'Ushirika'), character: () => t('Character', 'Tabia'), relationships: () => t('Family and relationships', 'Familia na mahusiano'), service: () => t('Service', 'Huduma'), witness: () => t('Witness', 'Kushuhudia'), purpose: () => t('Purpose', 'Kusudi') };
export const EQUIPMENT = { projector: () => t('Projector or screen', 'Projekta au skrini'), sound: () => t('Sound system', 'Vyombo vya sauti'), internet: () => t('Internet', 'Intaneti'), power: () => t('Electricity', 'Umeme'), chairs: () => t('Enough chairs', 'Viti vya kutosha') };
