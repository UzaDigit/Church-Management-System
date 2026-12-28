/**
 * "Safari Fupi ya Wokovu": four short stops, from the teaching of "Safari ya Kugundua Kusudi" by Eng. Kabenda Balete.
 * Every text is [English, Kiswahili]. An everyday picture comes first, then the Scripture. English verses: World English Bible.
 */
export const OPEN = {
    not_saved: ['No pressure here, and no test. In about five minutes we will look at one simple thing: how God opens the way back to Himself. Go at your own pace, and stop whenever you like.',
        'Hapa hakuna shinikizo wala mtihani. Kwa dakika kama tano tutaangalia jambo moja rahisi: jinsi Mungu anavyofungua njia ya kurudi kwake. Nenda kwa mwendo wako, na unaweza kusimama wakati wowote.'],
    unsure: ['Having questions is a good place to start. You do not need to call yourself anything here. Just look around, think, and ask whatever you want.',
        'Kuwa na maswali ni mahali pazuri pa kuanzia. Hapa huhitaji kujiita jina lolote. Angalia, tafakari, na uulize chochote unachotaka.'],
    saved: ['It is good to have you here. Think of this as going back to the roots: a tree that has stood for many years still drinks from them. Come and look at the foundation again, give thanks, and sharpen your purpose in the Kingdom.',
        'Tunafurahi uko hapa. Ichukulie kama kurudi kwenye mizizi: hata mti wa miaka mingi bado unakunywa kupitia mizizi yake. Njoo tuangalie msingi tena, tushukuru, na tunoe kusudi lako katika Ufalme.'],
    unknown: ['Whoever you are and wherever you are in life, there is room for you here. In about five minutes and four short stops, we will look at what salvation really means.',
        'Wewe ni nani na uko wapi maishani, hapa kuna nafasi yako. Kwa dakika kama tano na vituo vinne vifupi, tutaangalia wokovu ni nini hasa.'],
};
export const MEANING = ['Salvation is not a religious label, a list of rules, or only a ticket to heaven. It is being **reconnected** with God, **restored** to who you were made to be, and **welcomed** into His Kingdom.',
    'Wokovu si jina la kidini, orodha ya sheria, wala tiketi ya kwenda mbinguni tu. Ni **kuunganishwa tena** na Mungu, **kurejeshwa** kuwa vile ulivyoumbwa, na **kukaribishwa** katika Ufalme wake.'];

export const STOPS = [
    {
        icon: '🌱', title: ['The original blueprint', 'Ramani ya mwanzo'], hook: ['**You had worth before you had work.**', '**Ulikuwa na thamani kabla hujapata kazi.**'],
        text: [['Think of the phone in your hand. The one who designed it knows best what it is for. In the same way, the best person to tell you who you are is the One who made you.', 'Fikiria simu iliyo mkononi mwako. Aliyeibuni ndiye anayejua vizuri ni ya nini. Vivyo hivyo, anayeweza kukuambia vizuri wewe ni nani ni Yule aliyekuumba.'],
            ['In Eden, people walked with God **before** they were given any task. First came friendship, then responsibility. So your worth did not begin with a job, a title, money, or what people say about you.', 'Katika Edeni, mwanadamu alikuwa karibu na Mungu **kabla** ya kupewa kazi yoyote. Ushirika ulitangulia, kisha jukumu. Kwa hiyo thamani yako haikuanza na kazi, cheo, fedha, wala maneno ya watu.']],
        verse: [['God created man in his own image.', 'Mungu akaumba mtu kwa mfano wake.'], ['Genesis 1:27', 'Mwanzo 1:27']],
        ask: ['Where does your worth begin?', 'Thamani yako inaanzia wapi?'], kind: 'choice',
        options: [
            [['In my work and what I achieve', 'Kwenye kazi na mafanikio yangu'], ['Many of us live that way, and it is tiring, because work can change tomorrow. The good news: God gave you worth before you had done anything.', 'Wengi wetu tunaishi hivyo, na inachosha, kwa sababu kazi inaweza kubadilika kesho. Habari njema: Mungu alikupa thamani kabla hujafanya lolote.']],
            [['In the God who made me', 'Kwa Mungu aliyeniumba'], ['Yes. 🌿 And nobody can take that away: not a lost job, not a mistake, not what people say.', 'Ndiyo. 🌿 Na hakuna anayeweza kukuondolea: si kupoteza kazi, si kosa, wala si maneno ya watu.']],
            [['In what people think of me', 'Kwenye maoni ya watu kunihusu'], ['It is natural to feel that. But people see only a part of you, and they change their minds. The One who made you sees all of you, and calls you His own work.', 'Ni kawaida kuhisi hivyo. Lakini watu wanaona sehemu yako tu, na hubadili mawazo. Aliyekuumba anakuona wote, na anakuita kazi ya mikono yake.']],
            [['I am still looking', 'Bado natafuta'], ['Thank you for being honest. That search is a good sign, and this journey is for exactly that. 💛', 'Asante kwa kusema ukweli. Kutafuta huko ni dalili njema, na safari hii ni kwa ajili hiyo hasa. 💛']],
        ],
    },
    {
        icon: '📶', title: ['The signal drop', 'Mtandao ulipokatika'], hook: ['**A good phone without signal is still a phone, but something is missing.**', '**Simu nzuri isiyo na mtandao bado ni simu, lakini kuna kitu kinakosekana.**'],
        text: [['It lights up. It takes pictures. But it cannot do what it was really made for, because it lost its connection. That is what sin did: it is first a **broken connection** with God. Lies, hatred and other wrongs are the fruit; the broken connection is the root.', 'Inawaka. Inapiga picha. Lakini haiwezi kufanya kile hasa ilichoundiwa, kwa sababu imepoteza muunganiko. Ndivyo dhambi ilivyofanya: kwanza ni **kukatika kwa uhusiano** na Mungu. Uongo, chuki na makosa mengine ni matunda; uhusiano uliokatika ndio mzizi.'],
            ['Or think of a shop manager who puts the owner’s instructions aside and runs the shop his own way. The shelves may look fine for a while, but the trust is already broken.', 'Au fikiria msimamizi wa duka anayeweka pembeni maelekezo ya mwenye duka na kuliendesha anavyotaka. Rafu zinaweza kuonekana nzuri kwa muda, lakini uaminifu umeshavunjika.'],
            ['Adam and Eve covered themselves with **fig leaves**. We do it too: religion, being busy, looking successful. Leaves cover the outside for a while. They do not repair the relationship. That is why God Himself came looking for us.', 'Adamu na Eva walijifunika kwa **majani ya mtini**. Nasi hufanya hivyo: dini, shughuli nyingi, kuonekana tumefanikiwa. Majani yanafunika nje kwa muda. Hayatengenezi uhusiano. Ndiyo maana Mungu mwenyewe alikuja kututafuta.']],
        verse: [['For the Son of Man came to seek and to save that which was lost.', 'Kwa maana Mwana wa Adamu alikuja kutafuta na kuokoa kile kilichopotea.'], ['Luke 19:10', 'Luka 19:10']],
        ask: ['In one line: what “leaf” do people often use to cover an emptiness inside? It can be your own, or one you have seen.', 'Kwa mstari mmoja: ni “jani” gani ambalo watu hutumia kufunika utupu wa ndani? Linaweza kuwa lako, au ulilowahi kuliona.'], kind: 'line',
        after: ['Thank you for thinking about that. 💛 God did not come to shame you for it. He came looking for you, as you are.', 'Asante kwa kutafakari hilo. 💛 Mungu hakuja kukuaibisha kwa ajili yake. Alikuja kukutafuta, vile ulivyo.'],
        skipped: ['That is fine. Some things are thought about quietly. God came looking for you, as you are.', 'Ni sawa. Mengine hutafakariwa kimya kimya. Mungu alikuja kukutafuta, vile ulivyo.'],
    },
    {
        icon: '🧾', title: ['The receipt and the open door', 'Risiti na mlango uliofunguliwa'], hook: ['**The debt is paid. The door is open.**', '**Deni limelipwa. Mlango uko wazi.**'],
        text: [['A **mirror** shows the dirt on your face, but it cannot wash you. God’s law is like that: it shows us our need. For the sickness itself we need medicine, and that is Jesus.', '**Kioo** kinaonyesha uchafu usoni, lakini hakiwezi kukuosha. Sheria ya Mungu ni hivyo: inatuonyesha hitaji letu. Kwa ugonjwa wenyewe tunahitaji tiba, na hiyo ni Yesu.'],
            ['On the cross Jesus said, “It is finished” (in Greek, **Tetelestai**), a word that could also speak of a debt fully paid. It is like holding a **receipt** marked PAID: nobody can ask you for that money again.', 'Msalabani Yesu alisema, “Imekwisha” (kwa Kigiriki, **Tetelestai**), neno ambalo lingeweza pia kutumika kwa deni lililolipwa lote. Ni kama kushika **risiti** iliyoandikwa IMELIPWA: hakuna anayeweza kukudai tena.'],
            ['Then He rose. The empty tomb shows that the payment was accepted, and it opens a **door** to a new life. A door may be open, and we still have to walk through it. That step is faith.', 'Kisha akafufuka. Kaburi lililo wazi linaonyesha kwamba malipo yalikubaliwa, na linafungua **mlango** wa maisha mapya. Mlango unaweza kuwa wazi, lakini bado tunahitaji kuupita. Hatua hiyo ndiyo imani.']],
        verse: [['For by grace you have been saved through faith, and that not of yourselves; it is the gift of God.', 'Kwa maana mmeokolewa kwa neema, kwa njia ya imani; ambayo hiyo haikutokana na nafsi zenu, ni kipawa cha Mungu.'], ['Ephesians 2:8', 'Waefeso 2:8']],
        ask: ['True or false: “I must first become good enough, and then God will accept me.”', 'Kweli au si kweli: “Lazima kwanza niwe mwema wa kutosha, ndipo Mungu anikubali.”'], kind: 'choice',
        options: [
            [['True', 'Kweli'], ['Many of us grew up thinking so. But nobody gets well first and then takes the medicine. We come as we are; the change grows afterwards, as fruit, because we are now connected.', 'Wengi wetu tumekua tukifikiri hivyo. Lakini hakuna anayepona kwanza ndipo anywe dawa. Tunakuja vile tulivyo; mabadiliko hukua baadaye, kama matunda, kwa sababu sasa tumeunganishwa.']],
            [['Not true', 'Si kweli'], ['That is it. 🙌 It is a gift, not wages. A good life grows from it, as fruit grows on a living tree; it is not the price of it.', 'Ndiyo hivyo. 🙌 Ni zawadi, si mshahara. Maisha mema hukua kutoka humo, kama matunda kwenye mti ulio hai; si bei yake.']],
            [['I am not sure', 'Sina uhakika'], ['A fair answer. Think of a gift from someone who loves you: you do not pay first. You open your hands and receive it.', 'Ni jibu la haki. Fikiria zawadi kutoka kwa anayekupenda: hulipi kwanza. Unafungua mikono na kuipokea.']],
        ],
    },
    {
        icon: '🏠', title: ['Welcome home', 'Karibu nyumbani'], hook: ['**Not just forgiven. You belong.**', '**Si kusamehewa tu. Una kwenu.**'],
        text: [['Think of someone who has lived for years as an outsider in a country, and one day receives **citizenship**. The address may be the same, but everything has changed: a new name on the paper, new rights, a new family, someone to answer for them.', 'Fikiria mtu aliyeishi miaka mingi kama mgeni katika nchi, kisha siku moja akapewa **uraia**. Anwani inaweza kuwa ileile, lakini kila kitu kimebadilika: jina jipya kwenye karatasi, haki mpya, familia mpya, na wa kumtetea.'],
            ['That is what God does for those who trust in Jesus: He moves them from darkness into the Kingdom of His Son. You are a **child** in the house, and an **ambassador** where you live: at home, at work, in business, on your street.', 'Ndivyo Mungu anavyowafanyia wanaomwamini Yesu: anawahamisha kutoka gizani na kuwaingiza katika Ufalme wa Mwanawe. Wewe ni **mtoto** nyumbani mwake, na **balozi** mahali unapoishi: nyumbani, kazini, kwenye biashara, mtaani.'],
            ['So the Kingdom is not only where we go one day. It begins now, in how we live under a good King.', 'Kwa hiyo Ufalme si mahali tutakapokwenda siku moja tu. Unaanza sasa, kwa namna tunavyoishi chini ya Mfalme mwema.']],
        verse: [['Who delivered us out of the power of darkness, and translated us into the Kingdom of the Son of his love.', 'Naye alituokoa katika nguvu za giza, akatuhamisha na kutuingiza katika ufalme wa Mwana wa pendo lake.'], ['Colossians 1:13', 'Wakolosai 1:13']],
        kind: 'end',
    },
];

/** For someone who is already saved: thanks, not a new beginning. */
export const THANKS = ['Father, thank you for bringing me out of darkness and into the Kingdom of your Son. Thank you that my debt is paid, and that I am your child. Take me back to the root: let me know you more, and not only work for you. Use my home, my work and my gifts to show what you are like. Amen.',
    'Baba, asante kwa kunitoa gizani na kuniingiza katika Ufalme wa Mwanao. Asante kwa kuwa deni langu limelipwa, na mimi ni mtoto wako. Nirudishe kwenye mzizi: nikujue zaidi, si kukufanyia kazi tu. Tumia nyumba yangu, kazi yangu na vipawa vyangu kuonyesha jinsi ulivyo. Amina.'];

/** Questions people often ask. 'words' find the answer to a question someone wrote. The answer is simple and has one everyday picture. */
export const ANSWERS = [
    { words: ['saved mean', 'what is salvation', 'salvation mean', 'being saved', 'kuokoka ni', 'wokovu ni', 'maana ya', 'okoka maana'], q: ['What does it mean to be saved?', 'Kuokoka maana yake nini?'], a: ['It is being connected to God again through Jesus. Like a phone that finds its signal: it is the same phone, but now it can do what it was made for. It is not changing your religion or joining a new church.', 'Ni kuunganishwa tena na Mungu kupitia Yesu. Kama simu inayopata mtandao: ni simu ileile, lakini sasa inaweza kufanya ilichoundiwa. Si kubadili dini wala kujiunga na dhehebu jipya.'] },
    { words: ['too much', 'too many', 'forgive me', 'great sin', 'bad things', 'deserve', 'worthy', 'dhambi nyingi', 'dhambi kubwa', 'nimekosa sana', 'atanisamehe', 'sistahili', 'mbaya sana'], q: ['I have done many wrong things. Can God still receive me?', 'Nimefanya mabaya mengi. Je, Mungu bado anaweza kunipokea?'], a: ['Yes. A doctor does not send you away because you are very ill; that is why he is there. Jesus paid the whole debt, not only the small part.', 'Ndiyo. Daktari hakufukuzi kwa sababu unaumwa sana; ndiyo maana yupo. Yesu alilipa deni lote, si sehemu ndogo tu.'] },
    { words: ['sin again', 'fall again', 'fail again', 'keep sinning', 'fall back', 'nikianguka', 'nikikosea', 'nikirudia', 'nikitenda dhambi', 'kuanguka tena'], q: ['What if I fall again afterwards?', 'Je, nikianguka tena baadaye?'], a: ['A child who falls while learning to walk is still a child of the house. The parent lifts them up. When you fall, do not hide; tell God, get up, and go on. Change takes time.', 'Mtoto anayeanguka akijifunza kutembea bado ni mtoto wa nyumbani. Mzazi humwinua. Ukianguka, usijifiche; mwambie Mungu, inuka, uendelee. Mabadiliko huchukua muda.'] },
    { words: ['how do i know', 'be sure', 'certain', 'assurance', 'do not feel', "don't feel", 'nitajuaje', 'uhakika', 'sihisi', 'sijisikii'], q: ['How can I be sure that I am saved?', 'Nitajuaje kwamba nimeokoka?'], a: ['By what Jesus did, not by how you feel today. If you hold a receipt marked PAID, it stays true on a sad day too. Feelings come and go; His word stays.', 'Kwa kile Yesu alichofanya, si kwa unavyojisikia leo. Ukiwa na risiti iliyoandikwa IMELIPWA, inabaki kweli hata siku ya huzuni. Hisia huja na kuondoka; neno lake linabaki.'] },
    { words: ['baptis', 'baptiz', 'ubatizo', 'batizwa'], q: ['Do I have to be baptised first?', 'Je, lazima nibatizwe kwanza?'], a: ['You are received by faith. Baptism then shows it openly, like a wedding ring: the ring does not make the love, it tells everyone about it. When you want to be baptised, we can talk with you about it.', 'Unapokelewa kwa imani. Kisha ubatizo unaionyesha wazi, kama pete ya ndoa: pete haitengenezi upendo, bali inautangaza. Ukitaka kubatizwa, tunaweza kuzungumza nawe.'] },
    { words: ['good person', 'good works', 'good deeds', 'help people', 'matendo mema', 'mtu mwema', 'nasaidia'], q: ['I am a good person. Is that not enough?', 'Mimi ni mtu mwema. Je, haitoshi?'], a: ['Goodness is beautiful, and it matters. But a lamp can be clean and well made and still give no light until it is connected. Good works grow from the connection; they cannot replace it.', 'Wema ni mzuri, na una maana. Lakini taa inaweza kuwa safi na nzuri na bado isitoe mwanga hadi iunganishwe. Matendo mema hukua kutoka kwenye muunganiko; hayawezi kuchukua nafasi yake.'] },
    { words: ['my church', 'leave my', 'which church', 'denomination', 'catholic', 'lutheran', 'pentecost', 'kanisa langu', 'dhehebu', 'katoliki', 'kuhama', 'nibadili dini'], q: ['Must I leave my church?', 'Je, lazima niache kanisa langu?'], a: ['This is about your connection with God, not about changing a membership card. When a phone gets its signal back, nobody asks you to change your house. Stay where you can grow, and ask us if you need a place.', 'Hili ni kuhusu uhusiano wako na Mungu, si kubadili kadi ya uanachama. Simu inapopata mtandao, hakuna anayekuambia uhame nyumba. Kaa mahali unapoweza kukua, na utuulize kama unahitaji pa kwenda.'] },
    { words: ['why did jesus', 'why jesus', 'have to die', 'kwa nini yesu', 'alikufa', 'msalaba'], q: ['Why did Jesus have to die?', 'Kwa nini Yesu alikufa?'], a: ['When a debt is real, someone must pay it. God did not pretend it was not there, and He did not leave us to carry it. In Jesus He paid it Himself. That is love and justice together.', 'Deni likiwa la kweli, lazima mtu alilipe. Mungu hakujifanya halipo, wala hakutuacha tulibebe. Ndani ya Yesu alililipa mwenyewe. Huo ni upendo na haki kwa pamoja.'] },
    { words: ['what next', 'after i pray', 'what now', 'what do i do', 'nifanye nini', 'baada ya', 'hatua gani'], q: ['What do I do after I pray?', 'Nifanye nini baada ya kuomba?'], a: ['Like a new plant, you need water and light, a little each day: talk to God, read a little of the Bible, and walk with other people. KDTC can walk with you.', 'Kama mche mpya, unahitaji maji na mwanga, kidogo kila siku: zungumza na Mungu, soma Biblia kidogo, na tembea na wengine. KDTC inaweza kutembea nawe.'] },
];
/** Words that mean someone may be in danger. A person is needed then, not a lesson. */
export const HARD = ['kill myself', 'suicide', 'end my life', 'want to die', 'hurt myself', 'no reason to live', 'kujiua', 'nijiue', 'nataka kufa', 'kujidhuru', 'nimechoka kuishi', 'sitaki kuishi', 'kujitoa uhai'];
const plain = (s) => ` ${s.toLowerCase().replace(/[^\p{L}\p{N}' ]/gu, ' ').replace(/\s+/g, ' ')} `;
export const isHard = (s) => HARD.some((w) => plain(s).includes(w));
export const answerTo = (s, all = ANSWERS) => { const w = plain(s); const best = all.map((a) => [a, a.words.filter((x) => w.includes(x.toLowerCase())).length]).sort((a, b) => b[1] - a[1])[0]; return best?.[1] ? best[0] : null; };

// ---------------------------------------------------------------- words an administrator changed (settings 'safari')
/** Every text that can be changed: where it is, what it is, and the text itself. */
export function fields() {
    const out = []; const add = (group, path, label, pair, long = false) => out.push({ group, path, label, pair, long });
    const who = { not_saved: ['Welcome: not saved yet', 'Makaribisho: hajaokoka'], unsure: ['Welcome: has questions', 'Makaribisho: ana maswali'], saved: ['Welcome: already saved', 'Makaribisho: ameokoka'], unknown: ['Welcome: not known', 'Makaribisho: haijulikani'] };
    for (const k in OPEN) add('start', `open.${k}`, who[k], OPEN[k], true);
    add('start', 'meaning', ['What salvation is', 'Wokovu ni nini'], MEANING, true);
    STOPS.forEach((s, n) => {
        const g = `stop${n + 1}`; const at = (x) => `stop${n + 1}.${x}`;
        add(g, at('title'), ['Title', 'Kichwa'], s.title); add(g, at('hook'), ['First bold line', 'Mstari wa kwanza'], s.hook); s.text.forEach((p, i) => add(g, at(`text${i}`), [`Paragraph ${i + 1}`, `Aya ya ${i + 1}`], p, true));
        add(g, at('verse'), ['Bible verse', 'Andiko'], s.verse[0], true); add(g, at('place'), ['Where the verse is', 'Andiko lilipo'], s.verse[1]); if (s.ask) add(g, at('ask'), ['Question or activity', 'Swali au zoezi'], s.ask, true);
        s.options?.forEach((o, i) => { add(g, at(`pick${i}`), [`Choice ${i + 1}`, `Chaguo la ${i + 1}`], o[0]); add(g, at(`say${i}`), [`Reply to choice ${i + 1}`, `Jibu la chaguo la ${i + 1}`], o[1], true); });
        if (s.after) { add(g, at('after'), ['Reply after writing', 'Jibu baada ya kuandika'], s.after, true); add(g, at('skipped'), ['Reply when nothing is written', 'Jibu asipoandika'], s.skipped, true); }
    });
    add('stop4', 'thanks', ['Prayer of thanks, for someone already saved', 'Sala ya shukrani, kwa aliyeokoka'], THANKS, true);
    return out;
}
/** The course as it is shown: the original, with the changed words in their places. */
export function course(own) {
    const w = own?.texts ?? {}; const is = (path, pair) => w[path] ?? pair;
    return {
        open: Object.fromEntries(Object.entries(OPEN).map(([k, v]) => [k, is(`open.${k}`, v)])), meaning: is('meaning', MEANING), thanks: is('thanks', THANKS), answers: own?.questions ?? ANSWERS,
        stops: STOPS.map((s, n) => { const at = (x) => `stop${n + 1}.${x}`; return { ...s, title: is(at('title'), s.title), hook: is(at('hook'), s.hook), text: s.text.map((p, i) => is(at(`text${i}`), p)), verse: [is(at('verse'), s.verse[0]), is(at('place'), s.verse[1])], ask: s.ask && is(at('ask'), s.ask), options: s.options?.map((o, i) => [is(at(`pick${i}`), o[0]), is(at(`say${i}`), o[1])]), after: s.after && is(at('after'), s.after), skipped: s.skipped && is(at('skipped'), s.skipped) }; }),
    };
}
