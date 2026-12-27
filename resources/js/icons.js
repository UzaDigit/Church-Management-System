import iBook from 'bootstrap-icons/icons/book.svg?raw';
import iPeople from 'bootstrap-icons/icons/people.svg?raw';
import iSchool from 'bootstrap-icons/icons/mortarboard.svg?raw';
import iMedia from 'bootstrap-icons/icons/broadcast.svg?raw';
import iHeart from 'bootstrap-icons/icons/heart.svg?raw';
import iWorld from 'bootstrap-icons/icons/globe-americas.svg?raw';
import iWork from 'bootstrap-icons/icons/briefcase.svg?raw';
import iBusiness from 'bootstrap-icons/icons/shop.svg?raw';
import iMusic from 'bootstrap-icons/icons/music-note-beamed.svg?raw';
import iCounsel from 'bootstrap-icons/icons/chat-heart.svg?raw';
import iPurpose from 'bootstrap-icons/icons/compass.svg?raw';
import iAnnounce from 'bootstrap-icons/icons/megaphone.svg?raw';
import iIdea from 'bootstrap-icons/icons/lightbulb.svg?raw';
import iHome from 'bootstrap-icons/icons/house-heart.svg?raw';
import iPhone from 'bootstrap-icons/icons/telephone-fill.svg?raw';
import iWhatsapp from 'bootstrap-icons/icons/whatsapp.svg?raw';
import iCalendar from 'bootstrap-icons/icons/calendar3.svg?raw';
import { t } from './i18n';

export const ICONS = { book: iBook, people: iPeople, school: iSchool, media: iMedia, heart: iHeart, world: iWorld, work: iWork, business: iBusiness, music: iMusic, counsel: iCounsel, purpose: iPurpose, announce: iAnnounce, idea: iIdea, home: iHome, phone: iPhone, whatsapp: iWhatsapp, calendar: iCalendar };
/** Icons the administrator may choose from on the About page. The server knows the same names (InfoController::ICONS). */
export const CHOICES = { book: () => t('Bible, book', 'Biblia, kitabu'), people: () => t('People', 'Watu'), school: () => t('Training', 'Mafunzo'), media: () => t('Media', 'Habari na mtandao'), heart: () => t('Love, service', 'Upendo, huduma'), world: () => t('Nations', 'Mataifa'), work: () => t('Work', 'Kazi'), business: () => t('Business', 'Biashara'), music: () => t('Music', 'Muziki'), counsel: () => t('Counsel', 'Ushauri'), purpose: () => t('Purpose', 'Kusudi'), announce: () => t('Evangelism', 'Uinjilisti'), idea: () => t('Understanding', 'Mtazamo'), home: () => t('Family', 'Familia') };
