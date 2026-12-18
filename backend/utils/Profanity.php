<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Becenév- és névszűrő: magyar és angol csúnyaszavak, rasszista és gyűlöletkeltő
 * kifejezések, valamint az egyszerű leet-helyettesítések (pl. n1gga, f4gg0t) kiszűrése.
 */
final class Profanity
{
    private const EN = <<<'WORDS'
nigger nigga niggas niggaz niggah nigguh niglet niglets nignog nignogs nigra nigras coon coons
coonass coontown porchmonkey porchmonkeys mooncricket mooncrickets spic spics spick spicks wetback
wetbacks beaner beaners greaser greasers chink chinks chinky gook gooks gooky gookie slope slopes
slant slanteye slanteyes zipperhead zipperheads kike kikes kikey yid yids yiddo wop wops dago dagos
guinea guineas polack polacks polak kraut krauts honky honkies honkey cracker crackers cracka
crackas peckerwood peckerwoods towelhead towelheads raghead ragheads sandnigger sandniggers
sandnigga sandniggas paki pakis currymuncher jap japs japie nip nips redskin redskins injun injuns
squaw squaws chingchong coolie coolies darkie darkies darky darkeys sambo sambos pickaninny
pickaninnies groid groids mudshark mudsharks oreo oreos uncletom banana coconut abo abos boong
boongs gyp gyppo gyppos gyppie didicoy pikey pikeys gypsy gypsies zigeuner zigeuners dunecoon
cameljockey yellowperil brownie brownies cholo cholos tacohead tacoheads tacobender burritobender
beandip borderhopper borderjumper spearchucker spearchuckers jigaboo jigaboos jiggaboo jiggaboos
coonhound coonhounds whitepower whitePride racewar ethniccleansing siegheil heilhitler gasthejews
hitlerwasright kkk klan klansman klansmen neonazi neonazis nazi nazis nazism hitler hitlers
hitlerite hitlerites fag fags faggot faggots fagged faggoty fagot fagots faggy dyke dykes bulldyke
bulldykes tranny trannies shemale shemales queer queers poof poofs poofter poofters battyboy
battyboys sodomite sodomites homo homos lesbo lesbos dykey fudgepacker fudgepackers bumboy bumboys
shirtlifter shirtlifters arsebandit arsebandits fuck fucks fucked fucker fuckers fucking fuckin
fuckface fuckfaces fuckhead fuckheads fucktard fucktards fuckwit fuckwits fuckwad fuckwads fuckboy
fuckboys fuckgirl fucktoy fuckmeat fuckdoll fuckdolls clusterfuck clusterfucks motherfuck
motherfucker motherfuckers motherfucking mofucka motherfucka dumbfuck dumbfucks dumbass dumbasses
jackass jackasses asshat asshats asswipe asswipes assface assfaces asshole assholes arsehole
arseholes arse arses arsewipe arsewipes ass asses assclown assclowns assbag assbags assbandit
assbandits assbeater assbeating assbite asscracker asscrack asscracks assfuck assfucker assfuckers
assjabber asskisser asskissers asskissing asslick asslicker asslickers asslicking assmonkey
assmonkeys assmunch assmuncher assmunchers asspirate asspirates assplay assplug shit shits shitty
shittier shittiest shithead shitheads shitface shitfaces shitstain shitstains shitbag shitbags
bullshit bullshits bullshitter bullshitters horseshit dogshit batshit dipshit dipshits chickenshit
apeshit holyshit pieceofshit pieceofcrap sonofabitch sonofabitches sunovabitch sunovabitches bitch
bitches bitchy bitching bitchass bitchface bitchtits bitcher bitchers bitchslap bitchslaps bastard
bastards bastardly cunt cunts cunty cuntface cuntbag cuntbags cuntlick cuntlicker cuntlickers
cunting twat twats twatface twatwaffle twathead pussy pussies pussylick pussylicker pussylickers
pussylips pussyface pussyhole pussypass cock cocks cockhead cockheads cockface cockbite cocksucker
cocksuckers cocksucking cocktease cockteaser cockwomble cockwombles dick dicks dickhead dickheads
dickface dickfaces dickwad dickwads dickweed dickweeds dickhole dickholes dickbag dickbags prick
pricks prickface bellend bellends knobhead knobheads knobend knobends wanker wankers wanking tosser
tossers tosspot tosspots bugger buggers buggered bollocks bollocking shag shagging shagger shaggers
slut sluts slutty sluttish slutface sluttiness whore whores whoring whoredom whoreface whorebag
manwhore manwhores skank skanks skanky skankface tramp tramps thot thots thotty jizz jizzed jizzing
jizzface cum cumming cummer cumdump cumdumpster cumslut cumsluts cumshot cumshots cumbucket cumrag
bukkake creampie creampies blowjob blowjobs handjob handjobs footjob footjobs rimjob rimjobs titjob
titjobs boobjob boobjobs deepthroat deepthroats masturbate masturbates masturbating masturbation
masturbator masturbators dildo dildos vibrator vibrators buttplug buttplugs anal anus anals
anilingus orgasm orgasms orgasmic erection erections ejaculate ejaculates ejaculation ejaculating
semen sperm precum porn porno pornhub pornographic pornographer pornographers pornstar pornstars xxx
xxxx xxxxx rape raped rapes raping rapist rapists raper rapers rapefantasy rapetoy pedo pedos
pedophile pedophiles pedophilia pedophilic molestor molestors molester molesters molest molests
molesting incest incestuous nympho nymphos nymphomaniac nymphomaniacs nymphomania lolita lolitas
loli lolicon shotacon hentai hentais rule34 bdsm bondage dominatrix sadist sadists sadomasochist
sadomasochism masochist masochists fetish fetishes footfetish sissy sissies sissification sissyboy
boobs boob boobies boobface tits titties titty titfuck titfucker nipple nipples areola areolas
clitoris clit clits clitty clitface labia vagina vaginas vajayjay cooch coochie penis penises penile
phallus testicle testicles scrotum ballsack ballbag taint gooch sext sexting sexted sexts sexchat
sexcam sexvideo sexvideos sexporn sexyporn hotsex hardcoreporn milf milfs gilf gilfs dilf dilfs
jailbait jailbaits twink twinks twinkie bbc bigblackcock bigblackdick bigdick bigtits bigboobs
bigcock bigass fatass fatasses lardass lardasses asscheek asscheeks assclap assclapping buttsex
butthead buttheads buttface buttfaces buttfuck buttfucker buttmunch shitsex shitfuck fucksex sexfuck
sextoy sexdoll sexdolls reversecowgirl doggystyle retard retards retarded retarding retardation tard
tards tardo tardos mongoloid mongoloids mong mongol mongo mongos spastic spastics spaz spazz spazzy
spazzing cripple cripples crippled midget midgets imbecile imbeciles imbecilic idiot idiots idiotic
moron morons moronic dumbhead dumbheads stupid stupidest stupidity dumbest loser losers looser
loosers scumbag scumbags scum trash trashy trashbag trashface vermin degenerate degenerates
degeneracy pervert perverts perverted perv pervs pervy freak freaks freaky weirdo weirdos psycho
psychos psychopath psychopaths psychopathic schizo schizos maniac maniacs maniacal creep creeps
creepy creeper terrorist terrorists terrorism isis alqaeda taliban jihadist jihadists suicidebomber
massshooter massmurderer murderer murderers killyourself kys godie dropdead burninhell incel incels
neckbeard neckbeards inceldom simp simps simping cuck cucks cuckold cuckolds soyboy soyboys
snowflake snowflakes libtard libtards rightard rightards feminazi feminazis feminazism commie
commies fascist fascists fascism pigface pighead pigheads dogface dogbreath bint bints slag slags
slaggy scrub scrubs chav chavs pissant pissants shite shites shitey shitehead prannet prannets
pillock pillocks plonker plonkers prat prats arsemonger fart farts fartface farting turd turds
turdface turdbrain douche douches douchebag douchebags douchey douchebaggery douchecanoe scrote
scrotes oldbag hags battleaxe kysfuck fuk fukk fukker fuka fukin fuking biatch biaatch stfu gtfo wtf
fuckyou fuckoff fuckall fuckstick fuckstain fucknugget fucknuggets shitlord shitbird shitcake
shitstorm whorehouse whorehouses whoreslut rapeyou rapetrain rapeface rapewhore naziskin naziskins
nazilover naziswine kysbitch kysyouslut killurself gofuckyourself slutbag slutbags slutbucket
sluthole slutwad cuntwaffle cuntstruck asshammer assmaster pissflaps pisswizard shitshow damn damned
crap crappy craps piss pissed pisses pissing pissface pisshead pissoff shutup shutyourmouth
WORDS;

    private const HU = <<<'WORDS'
kurva kurvak kurvakat kurvanak kurvara kurvabb kurvaanyad kurvaanyade kurvaanyadat kurvaanyjat
kurvaanyja anyakurva anyabaszo anyabaszosz kurvafiu kurvafiuk kurvalany kurvalanyok kurvaskodik
kurvalkodik kurvazik kurvazas kurvaz kurvaelet kurvaeg kurvaisten kurvafasz kurvagyerek
kurvagyerekek kurvapecer kurafi kurafik kurafijancsi kurafisag kurvakurva kurvafeju kurvaarcu
kurvapicsa kurvafej kurvaarc kurvaallat kurvaallatok kurvabanda kurvagyoker geci gecik gecis geciseg
gecizik gecizes geciskedik geciskedes gecizos gecigyerek gecifasz gecikurva geciarcu gecifeju
geciazanyad gecipofa gecisztor gecihaz fasz faszok faszom faszomat faszomatmar faszsag faszsagok
faszsagos faszagy faszarc faszbamenj faszkalap faszkalapok faszkalapoz faszkalapozas faszos faszra
faszba faszfej faszfejek faszfeju faszfejuseg faszszopo faszszopok faszszopas faszvero faszveres
faszmérő faszmeregetes faszmania faszlyuk lofasz lofaszsag lofaszok lofasznyi hulye hulyek hulyebb
hulyeseg hulyesegek hulyules hulyit hulyites hulyegyerek hulyegyerekek hulyeje hulyenek hulyez
hulyezik hulyeskedik buta butak butasag mamlasz mamlaszok barom baromarcu baromarcok baromallat
baromallatok baromkodik baromsag baromsagok baromkodas idiota idiotak idiotasag imbecilis
imbecilisek imbecilliseg debil debilis debilség retardalt retardaltak retardaltsag fogyatekos
fogyatekosok fogyatekossag nyomorek nyomorekok nyomoreksag gyoker gyokerek gyokerseg gyokerarcu
gyokerfeju gyokerkepu tusko tuskok tuskoFEJU tokfej tokfejek tokfeju tokhulye tokfilko tokfilkok
tokfejes fafej fafejek fafeju fafejuseg bunkó bunkók bunkosag bunkoarcu taho tahok tahosag suttyo
suttyok suttyosag proli prolik prolisag csolako csolakok csovesek csoves szutyok szutykok szutykos
szemet szemetlada szemetladak szemetarcu szemetkupac rohadek rohadekok rohadtsag rohadt rohadtak
rohadeka rohadekarcu ganet ganek ganes ganehanyo ganezik szar szarok szaros szarhazi szarhaziak
szarhazisag szarhaziarcu szararcu szararcok szarfaszu szarfaszuak szarzsak szarzsakok szaralak
szaralakok szarkupac szarkupacok szarsag szarsagok szarszagu szarba szarbamenj szarakodik szarakodas
szarakodos szarakodnak szarakodtok szarkevero szarkeverok fos fosok fosos fosat fosadek fosbajnok
foshalom fosszagu fostojas fosgepezet foszsak hugy hugyozik hugyozas hugyos hugyarcu hugyle fing
fingik fingas fingos fingarcu finghanyo segg seggfej seggfejek seggfeju seggfejuseg seggarc seggarcu
segglyuk segglyukak segges seggesek seggnyalo seggnyalok seggnyalas seggbe valag valagak valagu
valagarcu picsa picsak picas picsas picsaz picaszas picsazz picsaba faszagyu faszfejke faszszagu
szarul szarabb szarhazik szarhazizz szarhazizzal gecihulye gecifej gecizhet geciarc ribanc ribancok
ribancsag ribancos ribancarcu ringyo ringyok ringyos ringyosag lotyo lotyok lotyosag lotyoarcu
kokott kokottok prosti prostik szajha szajhak szajhasag szajhaarcu buzi buzik buzis buzisag buzizik
buzizas buzul buzero buzeral buzerlas buzerans buzeransok buzerancia buziskodik buziskodas buzifika
buziarcu buzifeju homokos homokosok homokossag homokoskodik neger negerek negerke negerecske
negerfiu negerlany negerarcu negerseg negerez negerezik negro negrok negerbebi negerszopo
negerszopok cigany ciganyok ciganyt ciganyoz ciganyozas ciganyozik ciganyoznak ciganybunozes
ciganybunozo ciganybanda ciganycsorda ciganyfeszek ciganygetto ciganykodik ciganykodas ciganypicsa
ciganykurva ciganygyerek ciganygyerekek ciganyozó cigo cigok cigozik cigozas zsido zsidok zsidot
zsidoz zsidozas zsidozik zsidozo zsidocsicska zsidocsicskak zsidogyulolet zsidogyulolo zsidoellenes
zsidoveres zsidokartya olah olahok olahoz tot totok totoz totaz tirpak tirpakok tirpakoskodik ruski
ruszki ruszkik ruszkizik ruszkizas budos budoscigany budoszsido budosneger budosparaszt budosbunko
budosproli budosromán budosruszki budosolah menjvisszaafoldedre menjvisszaahazadba
menjvisszatorokorszagba takarodjhaza feherszemét pina pinak pinas pinazik pinazas pinaba puna punak
punas punazik punci puncik puncis puncizik puncizas punciarcu puncifeju punna punnak csocs csocsok
csocsos csocsu csocsorészik csocsezik cicik cicis cicizik bimbó bimbók bimbos mellbimbo
mellbimbok nagymellu himvesszo himvesszok penisz peniszek vaginak huvely huvelyek klitorisz
szemeremtest here herek ondó ondóik ondózásporno orgazmus orgazmusok merevedes maszturbal
maszturbalas maszturbacio szex szexel szexeles szexelnek szexi szexis szexizik szexizes szexvideo
szexporno szexbolt szexshop szexualis pornok pornozik pornozas pornoszinész pornofilm pornovideo
oral oralis oralszex analis analszex szodomia szodomita zoofilia allatbaszo allatbaszas gyerekporno
gyermekporno pedofil pedofilek pedofilia eroszak eroszakol eroszakolas eroszakolo megeroszakol
megeroszakolt megeroszakolas nemieroszak zaklat zaklato zaklatas szexualiszaklatas balfek balfekek
balfacan balfacanok luke lukek nyamnyila nyamnyilak nyapic nyapicok pipogya pipogyak tutyimutyi
tutyimutyik mafla maflak kokler koklerek kontar kontarok pancser pancserek pojaca pojacak csirkefogo
csirkefogok gazember gazemberek gazficko gazfickok bitang bitangok korcs korcsok fattyu fattyuk
alavalo alavalok hitvany hitvanyok becstelen becstelenek sopredek sopredekek csocselek csocselekek
nacizmus naci nacik neonaci neonacik fasiszta fasisztak fasizmus hitlerista hitleristak komcsi
komcsik libsi libsik fidesznyik fidesznyikek hazaarulo hazaarulok faszoskodik ribanckodik
szajhaskodik fostos takarodj takarodjatok innen haza a menj anyadba baszdmeg baszodj baszodjal
baszni baszik baszott baszas baszogat baszogatas baszogatlak baszdki baszdgeci baszdkurva
baszodjameg szopofasz szopjle szopdki szopd anyad anyadat bazdmeg bazmeg
WORDS;

    private const CHAR_MAP = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o',
        'ú' => 'u', 'ü' => 'u', 'ű' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ß' => 'ss',
        'æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'œ' => 'oe', 'ý' => 'y', 'ž' => 'z',
        'š' => 's', 'č' => 'c', 'ř' => 'r', 'ě' => 'e', 'ů' => 'u', 'ł' => 'i',
    ];

    private const LEET_MAP = [
        '0' => 'o', '1' => 'i', '2' => 'z', '3' => 'e', '4' => 'a', '5' => 's',
        '6' => 'g', '7' => 't', '8' => 'b', '9' => 'g', '@' => 'a', '$' => 's',
        '!' => 'i', '|' => 'i', '+' => 't', '€' => 'e', '£' => 'i', '¥' => 'y',
        '#' => 'h', '§' => 's', '<' => 'c', 'l' => 'i',
    ];

    /** @var array<string, true>|null */
    private static ?array $wordSet = null;
    /** @var array<string, true>|null */
    private static ?array $collapsedSet = null;
    /** @var list<string>|null */
    private static ?array $longWords = null;
    /** @var list<string>|null */
    private static ?array $longCollapsed = null;

    /** Igaz, ha a név használható (nincs benne tiltott kifejezés). */
    public static function isNameAllowed(string $name): bool
    {
        return !self::containsProfanity($name);
    }

    /** Igaz, ha a szöveg tartalmaz tiltott kifejezést. */
    public static function containsProfanity(string $text): bool
    {
        self::loadDictionary();
        $base = self::baseText($text);
        $parts = preg_split('/[^a-z0-9@$!|+€£¥#§<>]+/u', $base, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $candidates = [];
        foreach ($parts as $part) {
            $norm = self::leet(preg_replace('/\d+$/', '', $part) ?? $part);
            if ($norm !== '') {
                $candidates[] = $norm;
            }
        }
        $compact = self::leet(preg_replace('/\d+$/', '', $base) ?? $base);
        if ($compact !== '') {
            $candidates[] = $compact;
        }

        foreach (array_unique($candidates) as $candidate) {
            if (isset(self::$wordSet[$candidate])) {
                return true;
            }
            $collapsed = self::collapse($candidate);
            // Csak ismétlődő betűs alaknál (pl. fuuuck) nézzük a sűrített alakot,
            // így egy rövid szó nem esik egy hosszabb szó sűrített alakjával össze.
            if ($collapsed !== $candidate && isset(self::$collapsedSet[$collapsed])) {
                return true;
            }
            foreach (self::$longWords as $word) {
                if (str_contains($candidate, $word)) {
                    return true;
                }
            }
            foreach (self::$longCollapsed as $word) {
                if (str_contains($collapsed, $word)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function loadDictionary(): void
    {
        if (self::$wordSet !== null) {
            return;
        }
        $set = [];
        $collapsed = [];
        $longWords = [];
        $longCollapsed = [];
        foreach (preg_split('/\s+/', self::EN . ' ' . self::HU, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $norm = self::normalize($word);
            if ($norm === '' || isset($set[$norm])) {
                continue;
            }
            $set[$norm] = true;
            $collapsedWord = self::collapse($norm);
            $collapsed[$collapsedWord] = true;
            if (strlen($norm) >= 6) {
                $longWords[] = $norm;
            }
            if (strlen($collapsedWord) >= 6) {
                $longCollapsed[$collapsedWord] = true;
            }
        }
        self::$wordSet = $set;
        self::$collapsedSet = $collapsed;
        self::$longWords = array_values(array_unique($longWords));
        self::$longCollapsed = array_keys($longCollapsed);
    }

    private static function baseText(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, self::CHAR_MAP);
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($converted !== false) {
            $text = $converted;
        }
        return strtolower($text);
    }

    private static function leet(string $text): string
    {
        $text = strtr($text, self::LEET_MAP);
        return preg_replace('/[^a-z]+/', '', $text) ?? '';
    }

    private static function normalize(string $text): string
    {
        return self::leet(self::baseText($text));
    }

    private static function collapse(string $text): string
    {
        return preg_replace('/(.)\1+/', '$1', $text) ?? $text;
    }
}
