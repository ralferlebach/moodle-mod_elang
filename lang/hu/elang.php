<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Hungarian strings for mod_elang.
 *
 * Not shipped: .gitattributes keeps every language pack except English out of
 * the release archive. This file exists to be uploaded to AMOS, where the
 * translator community owns it from then on.
 *
 * No 1.3.5 translation existed to follow, so terminology comes from Moodle's own
 * Hungarian pack — résztvevő, kísérlet, tevékenység, feliratok, tipp.
 *
 * Hungarian has its own reason for the count-neutral phrasing adopted in the
 * RC1 terminology review: after a numeral the noun stays singular, so
 * "{$a} szegmensek" would be wrong in a way that looks like a typo. Counts are
 * written as "Szegmensek: {$a}", which needs no agreement at all.
 *
 * One term is worth a native reviewer's attention: a gap is rendered as
 * **kihagyás**. Hungarian has no single settled word for a blank in a
 * fill-in-the-blank exercise — "hézag" is more a physical gap, "üres hely" is
 * descriptive rather than a term. kihagyás is the closest, but it is a choice.
 *
 * Strings not yet translated fall back to English, which is Moodle's normal
 * behaviour and makes a partial pack usable rather than broken.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedlanguages'] = 'Engedélyezett tartalomnyelvek';
$string['allowedlanguages_desc'] = 'Azok a tartalomnyelvek, amelyeket a rendszer videódiktálás létrehozásakor vagy szerkesztésekor felkínál. Ha egyet sem választ ki, a teljes nyelvlista jelenik meg. A tevékenység megtartja a mentett nyelvét akkor is, ha később eltávolítja innen.';
$string['allowtranscriptdownload'] = 'Az átirat letöltése a résztvevők által';
$string['allowtranscriptdownload_help'] = 'Ha be van kapcsolva, a résztvevők letölthetik az átirat munkalapját, amelyben minden kihagyás rejtve van, PDF, Word, OpenDocument vagy szöveg formátumban.

Alapértelmezés szerint ki van kapcsolva. Az erre jogosult oktatói munkatársak mindig letölthetik az átiratot, függetlenül ettől a beállítástól.';
$string['allowtranscriptdownload_label'] = 'A résztvevők letölthetik a munkalapot';
$string['attemptlimit'] = 'Engedélyezett kísérletek';
$string['attemptlimit_help'] = 'Hány kísérletet kezdhet el egy résztvevő. Minden elkezdett kísérlet számít, a megszakított is. Az osztályzat a legjobb befejezett kísérlet.

A korlátlan a gyakorláshoz illik. Értékelt tevékenységnél korlátozza a kísérleteket, és fontolja meg, hogy a megoldást csak az utolsó után teszi elérhetővé.';
$string['attemptlimit_unlimited'] = 'Korlátlan';
$string['cli_decommission_aborted'] = 'Megszakítva, semmi sem lett rögzítve.';
$string['cli_decommission_blocked'] = 'Az 1-es verzió régi adatainak eltávolítása blokkolva van:';
$string['cli_decommission_checkonly'] = 'Csak ellenőrzés, semmi sem lett rögzítve.';
$string['cli_decommission_confirm'] = 'Jóváhagyja az eltávolítást? A bővítmény következő frissítése ekkor visszavonhatatlanul eltávolítja az 1-es verzió régi adatait. A folytatáshoz írja be: „yes":';
$string['cli_decommission_help'] = 'A mod_elang 1-es verziójából származó régi adatok eltávolítása.

Ez a szkript csak a döntést rögzíti. Az elang_cues, elang_users, elang_help,
elang_check táblákat és az elang.options oszlopot a bővítmény következő
frissítése távolítja el, és csak akkor, ha akkor semmi sem blokkolja.

Options:
  --check    Megmutatja, mi maradt és mi blokkolja az eltávolítást; semmit sem rögzít.
  --approve  Rögzíti a jóváhagyást, ha semmi sem blokkolja.
  --yes      Nem kérdez rá (a --approve kapcsolóval).
  --revoke   Visszavon egy rögzített jóváhagyást.
  -h, --help Ez a súgó.';
$string['cli_decommission_left'] = 'Az 1-es verzió régi szerkezetei ezen az oldalon: {$a}';
$string['cli_decommission_noadmin'] = 'Nem található webhely-adminisztrátori fiók. A jóváhagyás egy ilyen fiókhoz kerül rögzítésre, ezért semmi sem lett rögzítve.';
$string['cli_decommission_noapproval'] = 'Nem volt rögzített jóváhagyás.';
$string['cli_decommission_orphans'] = 'Már nem létező tevékenységek régi sorai (a tábláikkal együtt törlődnek): {$a}';
$string['cli_migrate_aborted'] = 'Megszakítva, semmi sem lett sorba állítva.';
$string['cli_migrate_badblocksize'] = 'A --blocksize értékének pozitív egész számnak kell lennie.';
$string['cli_migrate_confirm'] = 'Ez sorba állít egy háttérfeladatot, amely a fent felsorolt tevékenységekhez megírja a 2-es verzió új adatait (tevékenységek feladatfutásonként: {$a}). Az 1-es verzió táblái és az elang.options érintetlenek maradnak. A folytatáshoz írja be: „yes”:';
$string['cli_migrate_dryrun'] = 'Csak próbafutás, semmi sem lett kiírva. Az átköltöztetéshez futtassa újra a --execute kapcsolóval.';
$string['cli_migrate_entry'] = 'Tevékenység {$a->id} „{$a->name}”: szegmensek: {$a->cues}, kihagyások: {$a->gaps}, résztvevők: {$a->learners}, értékelési algoritmus: {$a->algorithm}';
$string['cli_migrate_help'] = 'A mod_elang 1-es verziójú tevékenységeinek átköltöztetése a 2-es verzióra.

Options:
  --dry-run        Megmutatja, mi kerülne átköltöztetésre; semmit sem ír.
  --execute        Sorba állítja az átköltöztetés háttérfeladatát.
  --blocksize=<n>  Tevékenységek feladatfutásonként (alapértelmezés: {$a}; csak a --execute kapcsolóval).
  --yes            Nem kér megerősítést (csak a --execute kapcsolóval).
  -h, --help       Ez a súgó.

A --dry-run és a --execute közül pontosan az egyik szükséges.';
$string['cli_migrate_pending'] = 'Átköltöztetésre váró 1-es verziójú tevékenységek: {$a}';
$string['cli_migrate_queued'] = 'Az átköltöztetési feladat sorba lett állítva. A következő cron-futáskor fut le (php admin/cli/cron.php), vagy azonnal ezzel: php admin/cli/adhoc_task.php --execute';
$string['completiondetail_completionfinishattempt'] = 'Kísérlet befejezése';
$string['completionfinishattempt'] = 'A résztvevőnek be kell fejeznie egy kísérletet';
$string['cuepausemode'] = 'Szünet a felirat végén';
$string['cuepausemode_auto'] = 'Automatikus';
$string['cuepausemode_help'] = 'Megáll-e a médium a felirat végén.

* Automatikus — a lejátszás folytatódik, és csak addig áll meg a felirat végén, amíg éppen azon a feliraton dolgoznak, vagyis miután rákattintottak arra vagy valamelyik kihagyására, illetve amikor a billentyűzetfókusz valamelyikükön áll.
* Álljon meg minden megválaszolatlan feliratnál — a lejátszás minden olyan felirat végén megáll, amelyben még van üres kihagyás, és megvárja a folytatást.
* Soha ne álljon meg — a lejátszás a médium végéig fut.

Az első kettő egyike sem áll meg olyan feliratnál, amelynek minden kihagyása ki van töltve: az kész munka, és az ottani megállás hatás nélküli billentyűleütést kérne. Ez azt is jelenti, hogy a gyakorlat második átfutása csak ott áll meg, ahol még hiányzik valami.';
$string['cuepausemode_nostop'] = 'Soha ne álljon meg';
$string['cuepausemode_stop'] = 'Álljon meg minden megválaszolatlan feliratnál';
$string['decommission_blocker_pending'] = 'Még nem költöztetett 1-es verziós tevékenységek: {$a->count} (azonosítók: {$a->examples})';
$string['decommission_blocker_queued'] = 'Egy 1-es verziós költöztetési feladat sorban áll vagy fut.';
$string['decommission_blocker_stalesignoff'] = 'Jóváhagyott tevékenységek, amelyeknek 1-es verziós forrása vagy átköltöztetett verziója a jóváhagyás után megváltozott: {$a->count} (azonosítók: {$a->examples})';
$string['decommission_blocker_unapproved'] = 'Még jóvá nem hagyott költöztetett tevékenységek: {$a->count} (azonosítók: {$a->examples})';
$string['decommission_blocker_unclassified'] = 'Tevékenységek 1-es verziós régi sorokkal, de rögzített eredet nélkül: {$a->count} (azonosítók: {$a->examples})';
$string['decommission_blocker_unreviewedsignoff'] = 'Jóváhagyott tevékenységek tárolt ellenőrzési kivonat nélkül (a jóváhagyást soha nem vetették össze ellenőrzéssel): {$a->count} (azonosítók: {$a->examples})';
$string['editor_addcue'] = 'Szegmens hozzáadása';
$string['editor_addgap'] = 'Kihagyás létrehozása a kijelölésből';
$string['editor_addhint'] = 'Tipp hozzáadása';
$string['editor_addvariant'] = 'Változat hozzáadása';
$string['editor_advanced'] = 'Haladó beállítások';
$string['editor_algoexact'] = 'Pontos egyezés';
$string['editor_algorithm'] = 'Válaszok összehasonlítása';
$string['editor_algowordrecognized'] = 'Közeli válaszok elfogadása';
$string['editor_answers'] = 'Elfogadott változatok';
$string['editor_autosaved'] = 'Minden változtatás mentve.';
$string['editor_autosaveerror'] = 'Az automatikus mentés nem sikerült — próbálja újra a Mentés gombbal.';
$string['editor_captureend'] = 'Vége beállítása a lejátszásból';
$string['editor_capturestart'] = 'Kezdet beállítása a lejátszásból';
$string['editor_createdraft'] = 'Új piszkozat létrehozása';
$string['editor_cueactions'] = 'A szegmens műveletei';
$string['editor_cuecount'] = 'Szegmensek: {$a}';
$string['editor_cuenotsaved'] = 'Nincs mentve';
$string['editor_currentmedia'] = 'Jelenlegi médium:';
$string['editor_deletecue'] = 'Szegmens törlése';
$string['editor_deletegap'] = 'Kihagyás törlése';
$string['editor_emptytranscript'] = '(még nincs szöveg)';
$string['editor_endtime'] = 'Befejezés időpontja';
$string['editor_formatsubrip'] = 'SubRip (.srt)';
$string['editor_formatwebvtt'] = 'WebVTT (.vtt)';
$string['editor_gapcount'] = 'Kihagyások: {$a}';
$string['editor_gaphasalternatives'] = 'vannak elfogadott változatai';
$string['editor_gaphashints'] = 'vannak tippjei';
$string['editor_gapmode_exact'] = 'pontos egyezés';
$string['editor_gapmode_wordrecognized'] = 'közeli válaszok elfogadva';
$string['editor_gaprange'] = 'A kihagyás helye (karakterben)';
$string['editor_gaprangevalue'] = 'A kihagyás helye (karakterben): {$a->start}–{$a->end}';
$string['editor_gapunplaceable_outofrange'] = 'Ez a hiány a szövegen kívül esik, és nem mutatható a helyén.';
$string['editor_gapunplaceable_overlap'] = 'Ez a hiány átfed egy másikat, és nem mutatható a helyén.';
$string['editor_gotomedia'] = 'Ugrás a Médiához';
$string['editor_heading'] = 'Feliratok és kihagyások szerkesztése';
$string['editor_hints'] = 'Tippek';
$string['editor_hinttext'] = 'A tipp szövege';
$string['editor_hinttype'] = 'Típus';
$string['editor_hinttype_firstletter'] = 'Első betű';
$string['editor_hinttype_partial'] = 'Részleges';
$string['editor_hinttype_solution'] = 'Megoldás';
$string['editor_hinttype_text'] = 'Szabad szöveg';
$string['editor_hinttype_translation'] = 'Fordítás';
$string['editor_hinttype_wordlength'] = 'Szóhossz';
$string['editor_import'] = 'Feliratok importálása';
$string['editor_importappend'] = 'Hozzáfűzés a meglévő szegmensekhez';
$string['editor_importapply'] = 'Importálás';
$string['editor_importcancel'] = 'Mégse';
$string['editor_importcheck'] = 'Tartalom ellenőrzése';
$string['editor_importchecking'] = 'Ellenőrzés…';
$string['editor_importcuecount'] = 'Talált szegmensek';
$string['editor_importduration'] = 'Hossz';
$string['editor_importedcues'] = 'Importált szegmensek: {$a}';
$string['editor_importfilehint'] = 'Válasszon feliratokat tartalmazó WebVTT- (.vtt) vagy SubRip-fájlt (.srt).';
$string['editor_importformat'] = 'Formátum';
$string['editor_importfromfile'] = 'Fájl feltöltése';
$string['editor_importfromtext'] = 'Szöveg beillesztése';
$string['editor_importgapcount'] = 'Talált kihagyások';
$string['editor_importhint'] = 'Illessze be a WebVTT- vagy SubRip-tartalmat, majd importálja szegmensként.';
$string['editor_importparseerror'] = 'Ez a tartalom nem volt olvasható WebVTT- vagy SubRip-formátumként.';
$string['editor_importpastedtext'] = 'Beillesztett szöveg';
$string['editor_importreaderror'] = 'A fájl nem volt olvasható.';
$string['editor_importready'] = 'Importálásra kész';
$string['editor_importreplace'] = 'Minden szegmens cseréje';
$string['editor_importreplacedcues'] = 'A szegmensek lecserélve; újonnan importálva: {$a}';
$string['editor_importsource'] = 'Forrás';
$string['editor_importsummary'] = 'Amit a rendszer talált';
$string['editor_importtoolarge'] = 'Ez a fájl {$a->size} méretű; az importálás legfeljebb {$a->max} méretet fogad el.';
$string['editor_importwrongtype'] = 'Válasszon feliratfájlt ({$a}).';
$string['editor_insertafter'] = 'Szegmens beszúrása utána';
$string['editor_insertbefore'] = 'Szegmens beszúrása elé';
$string['editor_invalidtime'] = 'Adjon meg időt mm:ss.SSS formátumban, például 01:05.400.';
$string['editor_linkurl'] = 'Hivatkozás a kikereséshez';
$string['editor_linkurl_help'] = 'A kihagyás mellett jelenik meg, ahol a szó kikereshető. Hagyja üresen, ha nem kínál ilyen hivatkozást.';
$string['editor_loaderror'] = 'A szerkesztőt nem sikerült betölteni. Töltse újra az oldalt.';
$string['editor_loaderrorreason'] = 'A szerkesztőt nem sikerült betölteni: {$a}';
$string['editor_loading'] = 'A szerkesztő betöltése…';
$string['editor_maxlength'] = 'Legnagyobb hossz';
$string['editor_maxlength_help'] = 'Korlátozza, mennyit írhat be a résztvevő. A 0 azt jelenti, hogy nincs korlát.';
$string['editor_media'] = 'Média';
$string['editor_mediafile'] = 'Feltöltött fájl';
$string['editor_mediakind'] = 'A médium típusa';
$string['editor_medianone'] = 'Nincs';
$string['editor_mediaprovider'] = 'Szolgáltató';
$string['editor_mediaproviderref'] = 'A szolgáltató hivatkozása';
$string['editor_mediaproviderrefhint'] = 'Videóazonosító vagy hivatkozás szokásos alakban (például youtu.be/…).';
$string['editor_mediasaved'] = 'A médium mentve.';
$string['editor_mediaurl'] = 'A médium közvetlen URL-címe';
$string['editor_nocues'] = 'Még nincsenek szegmensek. Adjon hozzá egyet, vagy importáljon feliratokat.';
$string['editor_nocueselected'] = 'Válasszon szegmenst a listából a szerkesztéshez.';
$string['editor_nocuesmatch'] = 'Egyetlen szegmens sem felel meg ennek a keresésnek.';
$string['editor_nodraftnotice'] = 'Nincs szerkeszthető piszkozat. Az új piszkozat a közzétett változat másolataként indul; a tanulók a piszkozat közzétételéig továbbra is a közzétett változatot látják.';
$string['editor_nogaps'] = 'Nincsenek kihagyások';
$string['editor_nomedia'] = 'nincs';
$string['editor_nomedianotice'] = 'Először adja hozzá a videó- vagy hangfájlt a Média lapon. A feliratok a médiumhoz igazodnak időben, ezért a szerkesztőnek szüksége van rá, mielőtt szegmensekkel és kihagyásokkal dolgozhatna.';
$string['editor_novideotrack'] = 'Ez a böngésző nem tudja dekódolni a médium videósávját (csak a hang szól); a résztvevők fekete képet látnának. Kódolja át a fájlt H.264/MP4 formátumra (például az ffmpeg vagy a HandBrake segítségével), és töltse fel újra.';
$string['editor_onboardinggaps'] = 'Jelöljön ki egy szót egy szegmensben, és alakítsa kihagyássá.';
$string['editor_onboardingimport'] = 'Importáljon WebVTT- vagy SubRip-feliratokat, vagy vegye fel a szegmenseket kézzel.';
$string['editor_onboardingintro'] = 'Készítsen gyakorlatot három lépésben:';
$string['editor_onboardingmedia'] = 'Válasszon médiumot (feltöltés, URL-cím vagy szolgáltató).';
$string['editor_onboardingtitle'] = 'Kezdje el a gyakorlatot';
$string['editor_onlywarnings'] = 'Csak a figyelmeztetést tartalmazó szegmensek';
$string['editor_parsegaps'] = 'Kihagyásjelölések felismerése: a [szó] tippet engedélyező kihagyást hoz létre, a {szó} pedig anélkülit.';
$string['editor_penalty'] = 'Levonás';
$string['editor_poster'] = 'Borítókép';
$string['editor_preview'] = 'Résztvevői előnézet';
$string['editor_problem_afterduration'] = 'A befejezés a médium vége utánra esik.';
$string['editor_problem_endbeforestart'] = 'A befejezés a kezdéssel egyezik meg vagy megelőzi azt.';
$string['editor_problem_negativestart'] = 'A kezdés a felvétel kezdete elé esik.';
$string['editor_publish'] = 'Közzététel';
$string['editor_publishblocked'] = 'Néhány felirat még nem menthető. Javítsa őket a közzététel előtt.';
$string['editor_published'] = 'A változat közzétéve.';
$string['editor_removehint'] = 'Tipp eltávolítása';
$string['editor_removevariant'] = 'Eltávolítás';
$string['editor_repaircue'] = 'Befejezés javítása';
$string['editor_ruleapplied'] = 'A szabály alapján %count% kihagyás jött létre.';
$string['editor_ruleapply'] = '%count% kihagyás alkalmazása';
$string['editor_ruleerror'] = 'A kihagyásokat nem sikerült létrehozni.';
$string['editor_ruleeverynth'] = 'Minden n-edik szó';
$string['editor_rulefound'] = 'A szabály %count% kihagyást talált.';
$string['editor_rulegenerate'] = 'Kihagyások létrehozása';
$string['editor_ruleinterval'] = 'Lépésköz (n)';
$string['editor_ruletype'] = 'Kihagyási szabály';
$string['editor_rulewordlist'] = 'Elrejtendő szavak';
$string['editor_rulewords'] = 'Szólista';
$string['editor_save'] = 'Piszkozat mentése';
$string['editor_saved'] = 'A piszkozat mentve.';
$string['editor_savedwithproblems'] = 'Mentve lett, ami menthető volt; néhány felirat figyelmet igényel.';
$string['editor_saveerror'] = 'A piszkozatot nem sikerült menteni.';
$string['editor_savemedia'] = 'A médium mentése';
$string['editor_saving'] = 'Mentés…';
$string['editor_searchcues'] = 'Keresés a szegmensekben';
$string['editor_selecttext'] = 'Először jelölje ki az átiratban azt a szót, amelyet el kell rejteni.';
$string['editor_sizebytes'] = '{$a} B';
$string['editor_sizekb'] = '{$a} KB';
$string['editor_sizemb'] = '{$a} MB';
$string['editor_solution'] = 'Megoldás';
$string['editor_starttime'] = 'Kezdés időpontja';
$string['editor_timerange'] = '{$a->start} – {$a->end}';
$string['editor_transcript'] = 'Átirat';
$string['editor_unsaved'] = 'Nem mentett változtatások';
$string['editor_uploadmedia'] = 'Médiafájlok feltöltése';
$string['editor_variantisregex'] = 'A(z) {$a} kezelése reguláris kifejezésként';
$string['editor_variantmatching'] = 'Hogyan hasonlítja össze a rendszer az elfogadott változatokat';
$string['editor_warnemptysolution'] = 'Megoldás nélküli kihagyás';
$string['editor_warnnotranscript'] = 'Nincs szöveg';
$string['editor_warntiming'] = 'A vége nem a kezdés után van';
$string['editor_waveform'] = 'A hang hullámformája';
$string['elang:addinstance'] = 'Új videódiktálás hozzáadása';
$string['elang:attempt'] = 'Videódiktálás elvégzése';
$string['elang:deleteattempts'] = 'Résztvevői kísérletek törlése';
$string['elang:exportreports'] = 'Személyes adatokat tartalmazó jelentések exportálása';
$string['elang:exportsolution'] = 'A teljes átirat exportálása a megoldásokkal';
$string['elang:exporttranscript'] = 'A munkalap exportálása dokumentumként';
$string['elang:manage'] = 'Gyakorlatok tartalmának létrehozása és szerkesztése';
$string['elang:useregex'] = 'Reguláris kifejezések használata az elfogadott válaszokban';
$string['elang:view'] = 'Videódiktálás megtekintése';
$string['elang:viewreports'] = 'Résztvevői jelentések megtekintése';
$string['error_attemptlimitreached'] = 'Felhasználta a tevékenység összes engedélyezett kísérletét (legfeljebb: {$a}).';
$string['error_attemptnotinprogress'] = 'Ez a kísérlet már nincs folyamatban.';
$string['error_contentlimit'] = 'A tartalom túllép egy korlátot ({$a->what}: legfeljebb {$a->limit}).';
$string['error_couldnotobtainlock'] = 'A művelethez nem sikerült zárolást szerezni. Próbálja újra.';
$string['error_draftchanged'] = 'Az oldal által mutatott vázlatot időközben közzétették, elvetették vagy lecserélték. Semmi sem lett mentve; az oldal most az aktuális állapotot mutatja.';
$string['error_draftrevisionmismatch'] = 'Ez a piszkozat megváltozott, mióta betöltötte. Töltse be újra, és próbálja meg ismét.';
$string['error_duplicatecuekey'] = 'Két szegmens ugyanazt a „{$a}” kulcsot használja; minden szegmensnek egyedi kulcs kell.';
$string['error_duplicategapkey'] = 'Ugyanannak a szegmensnek két kihagyása ugyanazt a „{$a}” kulcsot használja; minden kihagyásnak egyedi kulcs kell.';
$string['error_duplicatehintlevel'] = 'Egy kihagyáshoz két tipp tartozik a(z) {$a}. szinten; minden szintnek egyedinek kell lennie.';
$string['error_foreigndraftarea'] = 'A feltöltési terület nem az Öné. Töltse fel újra a fájlt.';
$string['error_gapnotinattemptversion'] = 'Ez a kihagyás nem ehhez a kísérlethez tartozó gyakorlatváltozathoz tartozik.';
$string['error_importnocues'] = 'Ebből a tartalomból nem sikerült feliratot beolvasni. A WebVTT- vagy SubRip-fájlban minden felirat fölött időbélyegsor áll, például 00:00:01.000 --> 00:00:04.000.';
$string['error_importnotutf8'] = 'Ez a fájl nem érvényes UTF-8. Valószínűleg régebbi kódolással mentették — nyissa meg szövegszerkesztőben, és mentse újra UTF-8 formátumban.';
$string['error_importtoolarge'] = 'Ez a fájl {$a->size} méretű; az importálás legfeljebb {$a->max} méretet fogad el. Egy órafelvétel feliratfájlja ennél jóval kisebb, így ez aligha az.';
$string['error_importtoomanycues'] = 'Feliratok ebben a fájlban: {$a->count}; az importálás legfeljebb ennyit fogad el: {$a->max}.';
$string['error_invalidattemptlimit'] = 'Válasszon a felkínált kísérletszámok közül.';
$string['error_invalidcuepausemode'] = 'Válasszon a felkínált lehetőségek közül a felirat végi szünethez.';
$string['error_invalidcuetime'] = 'A szegmensek időpontjainak egész ezredmásodperceknek kell lenniük 0 és 24 óra között.';
$string['error_invalidgradingalgorithm'] = 'A(z) „{$a}” értékelési algoritmus nem exact és nem is wordrecognized.';
$string['error_invalidhintlevel'] = 'A tippszinteknek 1 és {$a} közötti egész számoknak kell lenniük.';
$string['error_invalidhinttype'] = 'A(z) „{$a}” tipptípus nem tartozik az engedélyezett típusok közé.';
$string['error_invalidisregex'] = 'Egy változat reguláris kifejezés jelölőjének 0-nak vagy 1-nek kell lennie.';
$string['error_invalidlinkurl'] = 'A kihagyás hivatkozásának http:// vagy https:// előtaggal kezdődő teljes címnek kell lennie.';
$string['error_invalidmaxlength'] = 'Egy kihagyás legnagyobb válaszhosszának karakterben 0 és {$a} között kell lennie.';
$string['error_invalidmediaduration'] = 'A média hosszának 0 és 86400 másodperc között kell lennie.';
$string['error_invalidmediafile'] = 'A feltöltött fájl nem olyan hang- vagy videofájl, amelyet ez a tevékenység le tud játszani.';
$string['error_invalidmediakind'] = 'A kiválasztott médiumtípus nem file, url vagy provider.';
$string['error_invalidmediamime'] = 'A médiatípusnak hang- vagy videotípusnak kell lennie, például video/mp4.';
$string['error_invalidpenalty'] = 'A tipphez tartozó levonásnak 0 és 1 között kell lennie.';
$string['error_invalidposterfile'] = 'A plakátnak JPEG-, PNG-, GIF- vagy WebP-képnek kell lennie.';
$string['error_invalidproviderref'] = 'A(z) „{$a}” nem felismert videóazonosító vagy hivatkozás ennél a szolgáltatónál.';
$string['error_invalidregexpattern'] = 'A(z) „{$a}” nem érvényes reguláris kifejezés.';
$string['error_invalidsolutionavailability'] = 'Válasszon a felkínált lehetőségek közül arra, mikor láthatják a résztvevők a megoldásokat tartalmazó átiratot.';
$string['error_invalidsolutionrelease'] = 'Válasszon a felkínált elérhetővé tételi lehetőségek közül.';
$string['error_invalidsourceurl'] = 'Adjon meg teljes címet, amely http:// vagy https:// előtaggal kezdődik, vagy YouTube-, illetve Vimeo-hivatkozást.';
$string['error_invalidsubtitleposition'] = 'Válasszon a felkínált lehetőségek közül a feliratok helyéhez.';
$string['error_invalidtext'] = 'A tartalomban üres kulcs vagy érvénytelen UTF-8 szöveg van.';
$string['error_invalidv1cuejson'] = 'Ezt az 1-es változatból származó szegmenst nem sikerült feldolgozni.';
$string['error_mediacombination'] = 'A tárolt média különböző médiafajták beállításait keveri.';
$string['error_mediafiletoolarge'] = 'A fájl nagyobb a megengedett {$a} méretnél.';
$string['error_mediaformstale'] = 'A média nem lett mentve: a vázlat az oldal betöltése óta máshol módosult (másik lap, a szerkesztő vagy egy közzététel). Az oldal most az aktuális állapotot mutatja; ellenőrizze, és mentse újra.';
$string['error_negativegapoffset'] = 'A kihagyás helye és hossza nem lehet negatív.';
$string['error_noaccesstoattempt'] = 'Nincs hozzáférése ehhez a kísérlethez.';
$string['error_nomorehints'] = 'Ehhez a kihagyáshoz nincs több tipp.';
$string['error_nopublishedversion'] = 'Ennek a gyakorlatnak még nincs közzétett tartalma.';
$string['error_postrequired'] = 'Ez a művelet csak az oldalon lévő gombjával hajtható végre.';
$string['error_regextoocostly'] = 'A(z) \'{$a}\' reguláris kifejezés ellenőrzése túl sokáig tarthat. Egyszerűsítse, például kerülje az olyan egymásba ágyazott ismétléseket, mint az (a+)+.';
$string['error_responsetoolong'] = 'A válasza túl hosszú. A karakterek legnagyobb száma ehhez a kihagyáshoz: {$a}.';
$string['error_solutionnotavailable'] = 'A megoldásokat tartalmazó átirat ebben a tevékenységben nem érhető el az Ön számára.';
$string['error_solutionreleasenolimit'] = 'A megoldás csak akkor várhat az utolsó kísérletre, ha a kísérletek száma korlátozott.';
$string['error_staleattemptstate'] = 'A kísérlet megjelenített állapota elavult. Töltse be újra a jelenlegi állapotot, és próbálja meg ismét.';
$string['error_toomanymediafiles'] = 'Egy változat csak egy médiafájlt és egy plakátképet tartalmazhat.';
$string['error_transcriptnotavailable'] = 'Ebben a tevékenységben nincs letölthető átirat.';
$string['error_unknowngaprule'] = 'Ismeretlen kihagyási szabálytípus: „{$a}”.';
$string['error_unknownmediaprovider'] = 'A(z) „{$a}” nem tartozik a támogatott médiaszolgáltatók közé.';
$string['error_v1alreadyapproved'] = 'A(z) {$a} tevékenység költöztetése már jóvá van hagyva.';
$string['error_v1decommissionblocked'] = 'Az 1-es verzió régi adatainak eltávolítása blokkolva van: {$a}';
$string['error_v1digestencoding'] = 'Az 1. verzió adatai itt: {$a} nem képezhetők le kanonikusan hash-sé (például érvénytelen UTF-8 miatt). Semmi, ami ezektől függ, nem ellenőrizhető, hagyható jóvá vagy távolítható el, amíg az adatokat ki nem javítják.';
$string['error_v1findingsnotaccepted'] = 'Az ellenőrzés eltéréseket talált ({$a}). Csak azután hagyja jóvá, hogy ezeket kifejezetten kivételként elfogadta.';
$string['error_v1lifecyclebusy'] = 'Jelenleg az 1-es verzió költöztetésének egy másik lépése fut. Próbálja újra egy pillanat múlva.';
$string['error_v1nolegacydata'] = 'Ezen az oldalon már nem maradt az 1-es verzióból származó régi adat.';
$string['error_v1notmigrated'] = 'A(z) {$a} tevékenység nem költöztetett 1-es verziós tevékenység.';
$string['error_v1removalinprogress'] = 'Az 1. verzió régi adatainak eltávolítása megkezdődött, de nem fejeződött be. Jóváhagyás, visszavonás, migráció és ellenőrzés csak akkor lesz újra lehetséges, ha egy frissítés befejezte az eltávolítást.';
$string['error_v1removalinterrupted_busy'] = 'mod_elang: az 1. verzió régi adatainak eltávolítása megkezdődött, de nem folytatható: éppen fut az 1. verzió migrációjának egy másik lépése. A bővítmény verziója változatlan marad; futtassa újra a frissítést.';
$string['error_v1removalinterrupted_stale'] = 'mod_elang: az 1. verzió régi adatainak eltávolítása megkezdődött, de a következő lépés előtt leállt, mert valami eltér a jóváhagyástól: {$a}. Semmi más nem lett eltávolítva, és a bővítmény verziója változatlan marad. Állítsa vissza a jóváhagyott állapotot (vagy az adatbázis biztonsági mentését), és futtassa újra a frissítést.';
$string['error_v1removalstarted'] = 'Az 1. verzió régi adatainak eltávolítása megkezdődött; további migráció nem állítható sorba.';
$string['error_v1stalereview'] = 'A(z) {$a} tevékenység költöztetése megváltozott az ellenőrzése óta, vagy sosem ellenőrizték. Ellenőrizze újra, és jóváhagyás előtt tekintse át az új eredményt.';
$string['error_versionnotadraft'] = 'Csak piszkozat állapotú változat szerkeszthető.';
$string['error_versionnotfound'] = 'A gyakorlat ezen változata már nem létezik.';
$string['error_versionnotpublishable'] = 'Ez a változat nem tehető közzé: {$a}';
$string['event_v1decommissionapproved'] = 'Az 1-es verzió régi adatainak eltávolítása jóváhagyva';
$string['event_v1migrationapproved'] = '1-es verzió költöztetése jóváhagyva';
$string['export_audienceafterlastattempt'] = 'A résztvevők akkor tölthetik le, ha minden kísérletüket felhasználták';
$string['export_audienceaftersubmission'] = 'A résztvevők akkor tölthetik le, ha befejeztek egy kísérletet az aktuális verzión';
$string['export_audiencealways'] = 'A résztvevők bármikor letölthetik';
$string['export_audiencestaff'] = 'Csak az erre jogosult oktatói munkatársak — a résztvevők számára nem érhető el';
$string['export_docx'] = 'Letöltés Word formátumban (DOCX)';
$string['export_downloadpdf'] = 'PDF letöltése';
$string['export_heading'] = 'Átirat exportálása';
$string['export_intro'] = 'Töltse le ennek a gyakorlatnak az átiratát több formátumban.';
$string['export_moreformats'] = 'További formátumok';
$string['export_nocontent'] = 'Még nincs közzétett átirat, amelyet exportálni lehetne.';
$string['export_odt'] = 'Letöltés OpenDocument formátumban (ODT)';
$string['export_solution'] = 'Átirat a megoldásokkal';
$string['export_solutionhint'] = 'A teljes szöveg, amelyben minden kihagyás megoldása látszik.';
$string['export_text'] = 'Letöltés szövegként';
$string['export_versionnote'] = 'Az exportálás a gyakorlat jelenleg közzétett változatán alapul.';
$string['export_worksheet'] = 'Munkalap (kihagyások elrejtve)';
$string['export_worksheethint'] = 'A szöveg, amelyben minden kihagyás rejtve van. Készen áll a résztvevői anyagként való kiosztásra.';
$string['filearea_media'] = 'Média';
$string['filearea_poster'] = 'Borítókép';
$string['gradingheading'] = 'A válaszok értékelése';
$string['gradingriskwarning'] = 'Ha a résztvevők megkaphatják a megoldást, amíg további kísérleteik maradnak, a megoldás birtokában javíthatnak az osztályzatukon, mert az osztályzat a legjobb befejezett kísérlet. Értékelt tevékenységnél korlátozza a kísérleteket, és a megoldást csak az utolsó engedélyezett kísérlet után tegye elérhetővé; gyakorlásnál ez szándékos.';
$string['import_badtiming'] = 'Az időbélyegsort nem sikerült beolvasni: {$a}';
$string['import_emptytranscript'] = 'A rendszer kihagyott egy szöveg nélküli szegmenst.';
$string['import_warnlinetoolong'] = 'A rendszer kihagyta ezt a blokkot: {$a->block}; az egyik sora hosszabb, mint amilyen egy feliratsor lehet (karakterek legnagyobb száma: {$a->max}).';
$string['jarothreshold'] = 'Hasonlósági küszöb';
$string['jarothreshold_help'] = 'A „Közeli válaszok elfogadása” beállítású kihagyásoknál ez a legkisebb Jaro-hasonlóság az elvárt és a beírt válasz között. Az 1 érték a nyelvspecifikus normalizálás utáni pontos egyezést követeli meg; az alacsonyabb értékek egyre eltérőbb írásmódokat is elfogadnak.';
$string['jarothresholdrange'] = 'A küszöbnek 0 és 1 között kell lennie.';
$string['language'] = 'A tartalom nyelve';
$string['language_help'] = 'Válassza ki a gyakorlat tartalmának nyelvét. Ez határozza meg a válaszok összehasonlítását, többek között a kis- és nagybetűk kezelését és az átírást. Válassza az „Általános (nincs megadva)” lehetőséget, ha nem kell nyelvspecifikus feldolgozás. Az új tartalomváltozatok ebből a beállításból indulnak.';
$string['language_none'] = 'Általános (nincs megadva)';
$string['limitname_answers'] = 'elfogadott válaszok kihagyásonként';
$string['limitname_characters'] = 'karakterek';
$string['limitname_contentchars'] = 'karakter szöveg a teljes verzióban';
$string['limitname_cues'] = 'feliratok';
$string['limitname_gaps'] = 'kihagyások';
$string['limitname_gapspercue'] = 'kihagyások feliratonként';
$string['limitname_hints'] = 'tippek kihagyásonként';
$string['limitname_regexanswers'] = 'reguláris kifejezéses válasz a teljes verzióban';
$string['limitname_totalanswers'] = 'elfogadott válasz a teljes verzióban';
$string['limitname_totalhints'] = 'tipp a teljes verzióban';
$string['media_cuenote'] = 'A meglévő feliratok és kihagyások megmaradnak, amikor médiumot vált. Az időzítésük nem igazodik automatikusan, ezért utána ellenőrizze őket a szerkesztőben.';
$string['media_current'] = 'Jelenlegi médium';
$string['media_heading'] = 'Média';
$string['media_intro'] = 'Válassza ki a videót vagy a hangot, amelyre ez a gyakorlat épül. A feliratok ehhez igazodnak időben, ezért ez az első lépés.';
$string['media_none'] = 'Ehhez a gyakorlathoz még nincs médium beállítva.';
$string['media_othersource'] = 'Más forrás';
$string['media_providerhint'] = 'Felismert szolgáltatók: {$a}. Minden más címet a rendszer közvetlen média-URL-ként használ.';
$string['media_sourceurl'] = 'A médium URL-címe';
$string['media_sourceurl_help'] = 'Fájl feltöltése helyett illessze be egy videó címét — YouTube- vagy Vimeo-hivatkozást, vagy egy médiafájl közvetlen címét.

Az itt megadott cím felülírja a feltöltött fájlt. Hagyja üresen, ha a fenti feltöltést szeretné használni.

A szolgáltatói videót a szolgáltató a saját keretében játssza le, amely nem jelzi a lejátszási időt. Az ilyen gyakorlat mindig a médium alatt mutatja a feliratokat, és sosem áll meg a felirat végén.

**Hová kerülnek az adatok.** A YouTube- vagy Vimeo-keret minden résztvevő böngészőjét összeköti az adott céggel, amely így megkapja a résztvevő IP-címét és eszközadatait. Alapértelmezés szerint a gyakorlat előbb rákérdez. Ha az intézményének saját médiaszervere van — Opencast, Panopto, Kaltura vagy hasonló —, inkább onnan illessze be a fájl közvetlen címét: a rendszer szokásos média-URL-ként kezeli, megőrzi a választott feliratpozíciót és szünetbeállítást, és nem kerül bele harmadik fél.';
$string['migratev1_acceptfindings'] = 'Áttekintettem az eltéréseket ({$a}), és kivételként elfogadom őket.';
$string['migratev1_activityheading'] = '{$a} tevékenység';
$string['migratev1_activitylabel'] = '{$a->name} (azonosító: {$a->id})';
$string['migratev1_approvalheading'] = 'Átköltöztetve, ellenőrzésre vár';
$string['migratev1_approvebutton'] = 'A költöztetés jóváhagyása';
$string['migratev1_approved'] = 'A(z) {$a} videódiktálás jóváhagyottként lett megjelölve.';
$string['migratev1_colactivity'] = 'Tevékenység';
$string['migratev1_colalgorithm'] = 'Értékelési algoritmus';
$string['migratev1_colcues'] = 'Szegmensek';
$string['migratev1_colgaps'] = 'Kihagyások';
$string['migratev1_colissues'] = 'Problémák';
$string['migratev1_collearners'] = 'Résztvevők';
$string['migratev1_confirmdecommission'] = 'Jóváhagyja az 1-es verzió régi tábláinak és az elang.options oszlopnak az eltávolítását? A bővítmény következő frissítése visszavonhatatlanul eltávolítja őket; addig a jóváhagyás visszavonható. Már nem létező tevékenységek régi sorai, amelyek a tábláikkal együtt törlődnek: {$a}.';
$string['migratev1_confirmmigrate'] = 'Ez sorba állít egy háttérfeladatot, amely a fent felsorolt minden tevékenységhez megírja a 2-es változat adatait. Az 1-es változat táblái és az elang.options érintetlenek maradnak. Folytatja?';
$string['migratev1_decommissionapproved'] = 'Az 1-es verzió régi adatainak eltávolítása jóvá van hagyva. A bővítmény következő frissítése hajtja végre.';
$string['migratev1_decommissionblocked'] = 'Az 1-es verzió régi adatainak eltávolítása még blokkolva van; lásd az alábbi listát.';
$string['migratev1_decommissionblockedintro'] = 'Az 1-es verzió régi adatainak eltávolítása blokkolva van, amíg:';
$string['migratev1_decommissionbutton'] = 'Az 1-es verzió régi adatai eltávolításának jóváhagyása';
$string['migratev1_decommissioned'] = 'Az 1-es verzió régi adatai el lettek távolítva: {$a}.';
$string['migratev1_decommissionheading'] = 'Az 1-es verzió régi adatainak eltávolítása';
$string['migratev1_decommissionintent'] = 'Egy frissítés leállt a(z) {$a} eltávolítása közben. Futtassa újra a frissítést: befejezi ezt a lépést, ha semmi más nem változott, egyébként leáll anélkül, hogy bármit eltávolítana.';
$string['migratev1_decommissionprogress'] = 'Egy megszakadt frissítés már eltávolította: {$a}. A befejezéshez futtassa újra a frissítést.';
$string['migratev1_decommissionready'] = 'Minden 1-es verziós tevékenység költöztetve és jóváhagyva. Jóváhagyhatja az 1-es verzió régi tábláinak és az elang.options oszlopnak az eltávolítását; a bővítmény következő frissítése visszavonhatatlanul végrehajtja.';
$string['migratev1_decommissionrevokebutton'] = 'Jóváhagyás visszavonása';
$string['migratev1_decommissionrevoked'] = 'Az 1-es verzió régi adatainak eltávolítására adott jóváhagyás vissza lett vonva.';
$string['migratev1_decommissionscheduled'] = 'Az eltávolítás jóváhagyva: {$a}. A bővítmény következő frissítése hajtja végre.';
$string['migratev1_decommissionstale'] = 'Az eltávolítás jóváhagyva: {$a}, de az 1-es verziós tevékenységek köre azóta megváltozott. A jóváhagyás nem hajtódik végre; vonja vissza, és hagyja jóvá újra.';
$string['migratev1_heading'] = 'Az 1-es változat tevékenységeinek átköltöztetése';
$string['migratev1_invalidlink'] = 'szegmensazonosító {$a->cueid}, kihagyás {$a->position}: {$a->url}';
$string['migratev1_legacyleft'] = 'Az 1-es verzió régi szerkezetei ezen az oldalon: {$a}';
$string['migratev1_migratebutton'] = 'Ezek a tevékenységek átköltöztetése';
$string['migratev1_noissues'] = 'Nincs';
$string['migratev1_nonepending'] = 'Nincs átköltöztetésre váró tevékenység az 1-es változatból.';
$string['migratev1_nonependingapproval'] = 'Nincs ellenőrzésre váró átköltöztetett tevékenység.';
$string['migratev1_notablespresent'] = 'Ezen az oldalon nem található az 1-es változat régi táblája. Nincs mit átköltöztetni.';
$string['migratev1_notverified'] = 'Még nincs ellenőrizve.';
$string['migratev1_orphanedcue'] = 'id_user={$a->userid} id_cue={$a->cueid} (nincs megfelelő átköltöztetett szegmens)';
$string['migratev1_orphanedgap'] = 'id_user={$a->userid} id_cue={$a->cueid} position={$a->position} (nincs megfelelő átköltöztetett kihagyás)';
$string['migratev1_parseerror'] = 'szegmensazonosító {$a->cueid} (sorszám {$a->number}): {$a->message}';
$string['migratev1_parseerrorcount'] = 'Feldolgozhatatlan szegmensek: {$a}';
$string['migratev1_pendingheading'] = 'Még nincs átköltöztetve';
$string['migratev1_queued'] = 'Az átköltöztetési feladat sorba lett állítva. A következő cron-futáskor fut le, vagy azonnal az admin/cli/adhoc_task.php --execute paranccsal.';
$string['migratev1_reviewstale'] = 'A költöztetés megváltozott a legutóbbi ellenőrzése óta. Jóváhagyás előtt ellenőrizze újra.';
$string['migratev1_verified'] = 'A(z) {$a} tevékenység költöztetése ellenőrizve. Tekintse át az alábbi eredményt.';
$string['migratev1_verifiedclean'] = 'Ellenőrizve: az átköltöztetett adatok eltérés nélkül megegyeznek az 1-es változat forrásával.';
$string['migratev1_verifieddiscrepancies'] = 'Az ellenőrzés eltéréseket talált az 1-es változat forrásához képest: {$a}';
$string['migratev1_verifybutton'] = 'Ellenőrzés';
$string['migratev1_verifyfailed'] = 'Ezt a tevékenységet nem sikerült ellenőrizni: {$a}';
$string['modulename'] = 'Videódiktálás';
$string['modulename_help'] = 'A videódiktálás tevékenységben a résztvevők időkóddal ellátott feliratok kihagyásait töltik ki, miközben videót néznek vagy hallgatnak.

Az oktatók WebVTT- vagy SubRip-feliratfájlt importálnak, szavakat vagy kifejezéseket jelölnek meg kihagyásként, és beállítják, mennyire szigorúan hasonlítsa össze a rendszer a válaszokat. A résztvevők szegmensről szegmensre haladnak az átiraton, pontlevonással járó tippeket kérhetnek, és azonnal visszajelzést kapnak.';
$string['modulenameplural'] = 'Videódiktálások';
$string['nav_exportshort'] = 'Exportálás';
$string['nav_media'] = 'Média';
$string['nav_reports'] = 'Kísérletek';
$string['nav_subtitles'] = 'Feliratok és kihagyások';
$string['noinstances'] = 'Ebben a kurzusban nincsenek videódiktálások.';
$string['overview_attempts'] = 'Kísérletek';
$string['playbackheading'] = 'Lejátszás és feliratok';
$string['playbackoverlayhint'] = 'A képre helyezett felirat csak az éppen futó feliratot mutatja, ezért a lejátszás mindig megáll annak a feliratnak a végén, amelyben még van kitöltendő kihagyás. Itt nincs mit választani.';
$string['playbackproviderhint'] = 'A YouTube- vagy Vimeo-videót a szolgáltató játssza le a saját keretében, amely nem jelzi a lejátszási időt. Az ilyen gyakorlat mindig a médium alatt mutatja a feliratokat, és sosem áll meg a felirat végén, bármit is választ fent. A feltöltött fájlok és a közvetlen média-URL-ek mindkét beállítást követik.';
$string['player_check'] = 'Válasz ellenőrzése';
$string['player_consentaccept'] = 'A videó betöltése innen: {$a}';
$string['player_consentdetail'] = 'A lejátszás kapcsolatot létesít a böngészője és a(z) {$a} között. A(z) {$a} megkapja az IP-címét és az eszközére vonatkozó adatokat, és olvashatja a korábban elhelyezett sütiket. Semmi sem kerül elküldésre, amíg Ön nem dönt a videó betöltéséről.';
$string['player_consentheading'] = 'Ezt a videót a(z) {$a} szolgáltatja';
$string['player_exitfullscreen'] = 'Kilépés a teljes képernyőből';
$string['player_finish'] = 'Kísérlet befejezése';
$string['player_finished'] = 'A kísérlet befejezve. Pontszám: %score%%';
$string['player_finishincomplete'] = 'Még üres kihagyások: {$a}. Mégis befejezi a kísérletet?';
$string['player_fullscreen'] = 'Teljes képernyő';
$string['player_gaplabel'] = '%gap%. kihagyás';
$string['player_gaplink'] = 'Hivatkozás megnyitása';
$string['player_gaplinkfor'] = 'Hivatkozás megnyitása: {$a}';
$string['player_hint'] = 'Tipp megjelenítése';
$string['player_loaderror'] = 'A gyakorlatot nem sikerült betölteni. Töltse újra az oldalt.';
$string['player_loading'] = 'A gyakorlat betöltése…';
$string['player_nocontent'] = 'Még nincs közzétett gyakorlattartalom. Térjen vissza később.';
$string['player_novideotrack'] = 'A böngészője nem tudja megjeleníteni a médium videósávját; a hang ettől még szól. Jelezze az oktatójának.';
$string['player_outdatedattempt'] = 'Ezt a gyakorlatot frissítették, mióta elkezdte ezt a kísérletet. A korábbi tartalommal folytatja; fejezze be ezt a kísérletet, hogy legközelebb a frissített gyakorlaton dolgozhasson.';
$string['player_progress'] = 'Megválaszolt kihagyások: {$a->done} / {$a->total}';
$string['player_ready'] = 'A gyakorlat készen áll.';
$string['player_scorelabel'] = 'Pontszám: %score%%';
$string['player_stateaccepted'] = 'Elfogadva';
$string['player_statecorrect'] = 'Helyes';
$string['player_statehinted'] = 'Tipp felhasználva';
$string['player_statehintedwith'] = 'Tipp felhasználva: {$a}';
$string['player_stateincorrect'] = 'Helytelen';
$string['player_submitfailed'] = 'A válaszát nem sikerült menteni. Próbálja újra.';
$string['player_transcriptheading'] = 'Átirat';
$string['pluginadministration'] = 'A videódiktálás kezelése';
$string['pluginname'] = 'Videódiktálás';
$string['privacy_metadata_elang'] = 'Minden tevékenységnél annak a feljegyzése, ki hagyta jóvá az 1.x tartalom egyirányú átköltöztetését.';
$string['privacy_metadata_elang_attempt'] = 'Egy gyakorlat minden kísérleténél a tevékenység tárolja, ki végezte, mikor, meddig jutott és hogyan értékelték.';
$string['privacy_metadata_elang_attempt_answeredgaps'] = 'Hány kihagyást válaszolt meg a résztvevő ebben a kísérletben.';
$string['privacy_metadata_elang_attempt_attemptnumber'] = 'A kísérlet sorszáma az adott felhasználónál és tevékenységnél.';
$string['privacy_metadata_elang_attempt_correctgaps'] = 'Hány kihagyást fogadott el a rendszer helyesként ebben a kísérletben.';
$string['privacy_metadata_elang_attempt_exactgaps'] = 'Hány kihagyásra érkezett karakterre pontos válasz ebben a kísérletben.';
$string['privacy_metadata_elang_attempt_hintedgaps'] = 'Hány kihagyáshoz kért a résztvevő tippet ebben a kísérletben.';
$string['privacy_metadata_elang_attempt_score'] = 'Az ebben a kísérletben elért pontszám.';
$string['privacy_metadata_elang_attempt_state'] = 'Hogy a kísérlet folyamatban van, befejeződött vagy félbemaradt.';
$string['privacy_metadata_elang_attempt_timefinish'] = 'A kísérlet befejezésének időpontja.';
$string['privacy_metadata_elang_attempt_timemodified'] = 'A kísérlet legutóbbi frissítésének időpontja.';
$string['privacy_metadata_elang_attempt_timestart'] = 'A kísérlet megkezdésének időpontja.';
$string['privacy_metadata_elang_attempt_totalgaps'] = 'A kihagyások teljes száma abban a gyakorlatváltozatban, amelyhez ez a kísérlet tartozik.';
$string['privacy_metadata_elang_attempt_userid'] = 'A kísérletet végző felhasználó azonosítója.';
$string['privacy_metadata_elang_attempt_versionid'] = 'Az a gyakorlatváltozat, amelyen ez a kísérlet készült.';
$string['privacy_metadata_elang_check'] = 'Az 1. verzióról frissített webhelyen az 1. verzió által ellenőrzött válaszok, amíg a régi adatok el nem lesznek távolítva. A tanuló azonosítója nélkül tárolták őket, így személyhez nem rendelhetők.';
$string['privacy_metadata_elang_check_user'] = 'A tanuló által begépelt szöveg.';
$string['privacy_metadata_elang_migrationapproveduserid'] = 'Az a felhasználó, aki jóváhagyta ennek a tevékenységnek az átköltöztetését a mod_elang 1.x változatból. Azért tárolódik, hogy a jóváhagyás visszakövethető maradjon.';
$string['privacy_metadata_elang_response'] = 'Minden kihagyásnál, amelyet a résztvevő egy kísérleten belül megválaszol, a tevékenység tárolja a válasz szövegét és azt, hogyan értékelték.';
$string['privacy_metadata_elang_response_accepted'] = 'Hogy a választ helyesként fogadta-e el a rendszer ennél a kihagyásnál.';
$string['privacy_metadata_elang_response_hintlevel'] = 'A legmagasabb tippszint, amelyet a résztvevő ennél a kihagyásnál látott.';
$string['privacy_metadata_elang_response_responsetext'] = 'A szöveg, amelyet a résztvevő ebbe a kihagyásba írt.';
$string['privacy_metadata_elang_response_resultstate'] = 'Az a besorolás, amelyet az értékelés adott ennek a válasznak (pontos, felismert szó, helytelen vagy üres).';
$string['privacy_metadata_elang_response_score'] = 'Az a pontszám, amellyel ez a válasz hozzájárult, az esetleges tipplevonás után.';
$string['privacy_metadata_elang_response_timecreated'] = 'A válasz első beküldésének időpontja.';
$string['privacy_metadata_elang_response_timemodified'] = 'A válasz legutóbbi frissítésének időpontja.';
$string['privacy_metadata_elang_response_tries'] = 'Hányszor küldött be a résztvevő választ erre a kihagyásra.';
$string['privacy_metadata_elang_users'] = 'Az 1. verzióról frissített webhelyen minden tanuló utolsó előrehaladása az 1. verzióban, amelyet a régi adatok migráció utáni eltávolításáig megőrzünk.';
$string['privacy_metadata_elang_users_id_user'] = 'A tanuló.';
$string['privacy_metadata_elang_users_json'] = 'Amit a tanuló utoljára egy szakasz réseibe gépelt, és hogy használt-e segítséget.';
$string['privacy_metadata_elang_version'] = 'Minden tartalomváltozatnál a tevékenység tárolja, melyik felhasználó módosította utoljára.';
$string['privacy_metadata_elang_version_usermodified'] = 'Az a felhasználó, aki utoljára módosította ezt a tartalomváltozatot. Azért tárolódik, hogy visszakövethető legyen, ki szerkesztette a gyakorlat tartalmát.';
$string['privacy_metadata_v1decommissionapproval'] = 'A webhelyszintű jóváhagyás az 1. verzió adatainak eltávolítására, amelyet az eltávolítás lefutásáig megőrzünk.';
$string['privacy_metadata_v1decommissionapproval_value'] = 'Az adminisztrátor, aki jóváhagyta az eltávolítást, és mikor.';
$string['privacy_provider_externallink'] = 'Ha egy gyakorlat YouTube- vagy Vimeo-videóra épül, a megnyitása kapcsolatot létesít a résztvevő böngészője és az adott szolgáltató között. A bővítmény maga nem küld semmit, de a kapcsolatot a tevékenység váltja ki. Hogy egyáltalán sor kerül-e rá, az oldal szolgáltatói hozzájárulásra vonatkozó beállításától és a résztvevő beleegyezésétől függ.';
$string['privacy_provider_ipaddress'] = 'Az IP-cím, amelyről a résztvevő böngészője kapcsolódik.';
$string['privacy_provider_useragent'] = 'A böngésző által küldött böngésző- és eszközadatok.';
$string['provider_vimeo'] = 'Vimeo';
$string['provider_youtube'] = 'YouTube';
$string['providerconsent'] = 'Kérdezzen rá a YouTube vagy a Vimeo beágyazása előtt';
$string['providerconsent_desc'] = 'A YouTube- vagy Vimeo-videóra épülő gyakorlatok a videó helyett értesítést mutatnak, és csak a résztvevő beleegyezése után ágyazzák be. Enélkül a szolgáltató az oldal megnyitásakor azonnal megkapja a résztvevő IP-címét és böngészőadatait — még mielőtt bárki a lejátszásra kattintana. Csak akkor kapcsolja ki, ha az intézménye máshol szerzi be ezt a hozzájárulást.';
$string['report_actions'] = 'Műveletek';
$string['report_answered'] = 'Megválaszolva';
$string['report_attemptnumber'] = 'Kísérlet';
$string['report_back'] = 'Vissza az összes kísérlethez';
$string['report_correct'] = 'Helyes';
$string['report_countpercent'] = '{$a->count} ({$a->percent}%)';
$string['report_delete'] = 'Törlés';
$string['report_deleteconfirm'] = 'Véglegesen törli ezt a kísérletet és az összes válaszát? A művelet nem vonható vissza.';
$string['report_deleted'] = 'A kísérlet törölve lett.';
$string['report_exact'] = 'Pontos';
$string['report_export'] = 'Exportálás';
$string['report_filterany'] = 'Mind';
$string['report_filterapply'] = 'Szűrők alkalmazása';
$string['report_filterattempt'] = 'A kísérlet száma';
$string['report_filterfrom'] = 'Kezdve ettől';
$string['report_filterrangeerror'] = 'Az időszak vége korábbi, mint a kezdete.';
$string['report_filterreset'] = 'Szűrők törlése';
$string['report_filterstate'] = 'Állapot';
$string['report_filterto'] = 'Kezdve eddig';
$string['report_filteruser'] = 'Résztvevő';
$string['report_finished'] = 'Befejezve';
$string['report_fraction'] = '{$a->part} / {$a->total}';
$string['report_heading'] = 'Kísérletek';
$string['report_hinted'] = 'Tippel';
$string['report_hints'] = 'Tippszint';
$string['report_kpianswered'] = 'Megválaszolva';
$string['report_kpiattempts'] = 'Megjelenített kísérletek';
$string['report_kpiaverage'] = 'Átlagos pontszám (befejezett)';
$string['report_kpicorrect'] = 'Elfogadva';
$string['report_kpiexact'] = 'Teljesen helyes';
$string['report_kpifinished'] = 'Befejezve';
$string['report_kpihinted'] = 'Tippet használt';
$string['report_kpihintedgaps'] = 'Tippre volt szüksége';
$string['report_noattempts'] = 'Még nincsenek kísérletek.';
$string['report_nogaps'] = 'Annak a változatnak, amelyen ez a kísérlet készült, nincsenek kihagyásai.';
$string['report_nomatchingattempts'] = 'Egyetlen kísérlet sem felel meg ezeknek a szűrőknek.';
$string['report_noresponse'] = 'Nincs válasz';
$string['report_noscope'] = 'Ebben a tevékenységben nem tagja egyetlen olyan csoportnak sem, amelynek a kísérleteit láthatja, ezért nem jelennek meg kísérletek.';
$string['report_response'] = 'Válasz';
$string['report_result_empty'] = 'Üres';
$string['report_result_exact'] = 'Pontos';
$string['report_result_incorrect'] = 'Helytelen';
$string['report_result_wordrecognized'] = 'Felismert';
$string['report_score'] = 'Pontszám';
$string['report_solution'] = 'Megoldás';
$string['report_started'] = 'Megkezdve';
$string['report_state'] = 'Állapot';
$string['report_state_abandoned'] = 'Félbemaradt';
$string['report_state_finished'] = 'Befejezett';
$string['report_state_inprogress'] = 'Folyamatban';
$string['report_tries'] = 'Válaszkísérletek';
$string['report_user'] = 'Résztvevő';
$string['report_view'] = 'Megtekintés';
$string['reports'] = 'Jelentések';
$string['resetattempts'] = 'Az összes résztvevői kísérlet és válasz törlése';
$string['restore_learnerdataskipped'] = 'Vissza nem állított tanulói rekordok: {$a->count}. {$a->reason}';
$string['restore_reason_content'] = 'A tartalom megsérti a tartalmi szabályokat (korlátok, időpontok, pozíciók, levonások vagy reguláris kifejezések).';
$string['restore_reason_duplicatekey'] = 'A tartalomban ismétlődő szegmenskulcs, kihagyáskulcs vagy tippszint van.';
$string['restore_reason_extradraft'] = 'Egy tevékenységnek csak egy piszkozata lehet.';
$string['restore_reason_foreigngap'] = 'A megválaszolt kihagyás nem tartozik a próbálkozás változatához.';
$string['restore_reason_inconsistentattempt'] = 'A próbálkozás számlálói nem illenek a változatához.';
$string['restore_reason_media'] = 'A média nem felel meg a médiára vonatkozó szabályoknak.';
$string['restore_reason_notpublishable'] = 'A változat közzétettként van megjelölve, de nem tehető közzé.';
$string['restore_reason_regex'] = 'A tartalom reguláris kifejezéses válaszokat használ, amelyeket Ön ebben a tevékenységben nem használhat.';
$string['restore_reason_structure'] = 'Az adatok hibásak.';
$string['restore_reason_unmappeduser'] = 'A tanuló nem része a visszaállításnak.';
$string['restore_reason_unmappedversion'] = 'A próbálkozás feladatváltozata nem lett visszaállítva.';
$string['restore_scalemissing'] = 'A(z) „{$a}” értékeléséhez használt skála nincs benne a biztonsági mentésben. A tevékenység értékelés nélkül lett visszaállítva; válasszon pontozási típust a beállításaiban.';
$string['restore_unpublished'] = 'A(z) „{$a}” tevékenység közzétett változat nélkül lett visszaállítva. A tanulók akkor látják, amikor egy változatot közzétesznek.';
$string['restore_versionrejected'] = 'A(z) {$a->version}. változat nem lett visszaállítva. {$a->reason}';
$string['solutionavailability'] = 'Megoldásokat tartalmazó átirat a résztvevőknek';
$string['solutionavailability_aftersubmission'] = 'A kísérlet befejezése után';
$string['solutionavailability_always'] = 'Bármikor';
$string['solutionavailability_help'] = 'Mikor tölthetik le a résztvevők a teljes átiratot, amelyben minden kihagyás megoldása látszik.

* Soha — csak az oktatók tölthetik le.
* A kísérlet befejezése után — a résztvevő akkor töltheti le, ha befejezett egy kísérletet a feladat aktuális verzióján; lásd még: „A megoldás elérhetővé tétele".
* Bármikor — a résztvevő a válaszadás előtt is letöltheti.

Az erre jogosult oktatói munkatársak mindig letölthetik, függetlenül ettől a beállítástól.';
$string['solutionavailability_never'] = 'Soha';
$string['solutionrelease'] = 'A megoldás elérhetővé tétele';
$string['solutionrelease_final'] = 'Az utolsó engedélyezett kísérlet után';
$string['solutionrelease_finished'] = 'Bármely befejezett kísérlet után';
$string['solutionrelease_help'] = 'Akkor érvényes, ha a résztvevők a kísérletük után megkaphatják a teljes átiratot.

* Bármely befejezett kísérlet után — amint a résztvevő befejezett egy kísérletet az aktuális verzión. Gyakorláshoz illik: a megoldás elolvasása és az újabb próbálkozás szándékos.
* Az utolsó engedélyezett kísérlet után — csak ha a résztvevő az összes engedélyezett kísérletét felhasználta, és egy sincs folyamatban, így újabb nem következhet. Értékeléshez illik; korlátozott számú kísérletet igényel.

A feladat korábbi verzióján tett kísérlet sosem teszi elérhetővé egy újabb verzió megoldását.';
$string['subplugintype_elangscript'] = 'Írásrendszer-kezelő';
$string['subplugintype_elangscript_plural'] = 'Írásrendszer-kezelők';
$string['subtitleposition'] = 'A feliratok megjelenítése';
$string['subtitleposition_below'] = 'A médium alatt';
$string['subtitleposition_help'] = 'Hol jelennek meg az interaktív feliratok.

* A médium alatt — a teljes átirat a médium alatt áll saját görgethető területén, és követi a lejátszást.
* A videóban, lent vagy fent — csak az éppen futó felirat rajzolódik a médium fölé.

A csak hangot tartalmazó médiumnak nincs képe, amelyre rajzolni lehetne, ezért mindig a médium alatti megjelenítést használja. Maga a beállítás megmarad, és újra érvénybe lép, amint a tevékenység videót használ.';
$string['subtitleposition_overlaybottom'] = 'A videóban — lent';
$string['subtitleposition_overlaytop'] = 'A videóban — fent';
$string['task_migratev1_block'] = '1-es verziójú tevékenységek átköltöztetése: ebben a futásban {$a->block}, összesen függőben {$a->pending}.';
$string['task_migratev1_blockdone'] = 'Blokk kész: sikeres: {$a->succeeded}, sikertelen: {$a->failed}.';
$string['task_migratev1_failed'] = 'elang {$a->id}: SIKERTELEN — {$a->message}';
$string['task_migratev1_migrated'] = 'elang {$a->id}: átköltöztetve (szegmensek: {$a->cues}, kihagyások: {$a->gaps}, kísérletek: {$a->attempts}, válaszok: {$a->responses}, médiafájlok: {$a->media}, plakátképfájlok: {$a->posters}, feldolgozási hibák: {$a->parseerrors}, érvénytelen hivatkozások: {$a->invalidlinks}, árva válaszok: {$a->orphaned})';
$string['task_migratev1_requeued'] = 'Még vannak függőben lévő tevékenységek; egy újabb blokk lett sorba állítva.';
$string['task_migratev1activities'] = 'Az 1-es változat tevékenységeinek átköltöztetése';
$string['transcriptheading'] = 'Átirat a résztvevőknek';
$string['upgrade_v1approvaladopted'] = 'mod_elang: az 1. verzió régi adatainak folyamatban lévő eltávolítása mostantól az átköltöztetett verziókat is rögzíti.';
$string['upgrade_v1notremoved_blocked'] = 'mod_elang: az 1. verzió régi adatainak jóváhagyott eltávolítása nem történt meg: valami akadályozza. Lásd az 1. verzió migrációs oldalát.';
$string['upgrade_v1notremoved_busy'] = 'mod_elang: az 1. verzió régi adatainak jóváhagyott eltávolítása nem történt meg: az 1. verzió migrációjának egy másik lépése futott. A következő frissítés elvégzi.';
$string['upgrade_v1notremoved_stale'] = 'mod_elang: az 1. verzió régi adatainak jóváhagyott eltávolítása nem történt meg: a jóváhagyás óta megváltozott: {$a}. Vonja vissza a jóváhagyást, és ellenőrzés után hagyja jóvá újra.';
$string['upgrade_v1removed'] = 'mod_elang: az 1. verzió régi adatai eltávolítva ({$a}).';
$string['upgrade_v1signoffsreview'] = 'mod_elang: az 1. verzió ellenőrzési kivonat nélküli migrációs jóváhagyásai új ellenőrzést igényelnek: {$a->count} (azonosítók: {$a->ids})';
$string['validate_cueafterend'] = '{$a->where}: {$a->endtime} ms-nál ér véget, tehát a médium után ({$a->duration} ms). A lejátszás sosem jut el odáig.';
$string['validate_cueendbeforestart'] = '{$a}: a vége nem a kezdés után van.';
$string['validate_cuewhere'] = '{$a->sortorder}. szegmens ({$a->cuekey})';
$string['validate_emptysolution'] = 'A(z) {$a} megoldása üres.';
$string['validate_hintlevels'] = 'A(z) {$a} tippszintjei nem alkotnak egytől induló, folytonos sorozatot.';
$string['validate_negativetime'] = '{$a}: a kezdési időpont a felvétel kezdete elé esik.';
$string['validate_nocues'] = 'A változatnak nincsenek szegmensei.';
$string['validate_nogaps'] = 'A változatnak nincsenek megválaszolandó kihagyásai.';
$string['validate_nonpositivelength'] = 'A(z) {$a} karakterhosszának pozitívnak kell lennie.';
$string['validate_rangeoutside'] = 'A(z) {$a} karaktertartománya az átiratán kívül esik.';
$string['validate_rangeoverlap'] = 'A(z) {$a} karaktertartománya átfed egy másik kihagyással.';
$string['validate_unknownalgorithm'] = 'A(z) {$a->where} „{$a->algorithm}” értékelési algoritmusa ismeretlen.';
$string['validate_where'] = '{$a->gapkey} kihagyás a(z) {$a->cuekey} szegmensben';
$string['verify_algorithmmismatch'] = '{$a->gapkey} kihagyás: az értékelési algoritmus „{$a->actual}”, a várt „{$a->expected}” volt.';
$string['verify_attemptcount'] = 'Az átköltöztetett kísérletek száma {$a->actual}, a várt érték {$a->expected} különböző résztvevő az 1.x változatból.';
$string['verify_jarothreshold'] = 'A válaszok összehasonlításának küszöbe {$a->actual}, a várt érték {$a->expected} volt.';
$string['verify_missingattempt'] = '{$a} felhasználó: átköltöztetett kísérlet volt várható, de egy sem található.';
$string['verify_missingcue'] = '{$a} szegmens: az átköltöztetett szegmens hiányzik.';
$string['verify_missinggap'] = '{$a} kihagyás: az átköltöztetett kihagyás hiányzik.';
$string['verify_missinghint'] = '{$a} kihagyás: az 1-es változat itt engedett tippet, de egy sem lett átköltöztetve.';
$string['verify_nosource'] = 'A tevékenység 1-es verziós forrássorai már nem léteznek, így semmit sem lehetett összehasonlítani.';
$string['verify_orphancue'] = '{$a} szegmens: nem található megfelelő szegmens az 1-es változatból.';
$string['verify_orphangap'] = '{$a} kihagyás: nem található megfelelő kihagyás az 1-es változatból.';
$string['verify_rangemismatch'] = '{$a} kihagyás: a karaktertartomány nem egyezik az 1-es változat forrásával.';
$string['verify_responsecount'] = '{$a->userid} felhasználó: az átköltöztetett válaszok száma {$a->actual}, a várt érték {$a->expected} volt.';
$string['verify_solutionmismatch'] = '{$a->gapkey} kihagyás: a megoldás „{$a->actual}”, a várt „{$a->expected}” volt.';
$string['verify_transcriptmismatch'] = '{$a} szegmens: az átirat nem egyezik az 1-es változat forrásával.';
$string['verify_unexpectedhint'] = '{$a} kihagyás: az 1-es változat itt nem engedett tippet, mégis átköltöztetésre került egy.';
