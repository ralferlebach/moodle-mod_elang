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
 * Norwegian Bokmål strings for mod_elang.
 *
 * Not shipped: .gitattributes keeps every language pack except English out of
 * the release archive. This file exists to be uploaded to AMOS, where the
 * translator community owns it from then on.
 *
 * No 1.3.5 translation existed to follow, so terminology comes from Moodle's own
 * Norwegian Bokmål pack — deltaker, forsøk, aktivitet, undertekster, hint.
 *
 * This is Bokmål (nb) only. Nynorsk is a separate language pack with its own
 * AMOS maintainers, and producing one by mechanically transforming this file
 * would be guesswork rather than translation.
 *
 * Deliberately not derived from the Danish or Swedish packs. The three are
 * close enough that a machine could produce something plausible, and far enough
 * apart that it would be wrong in the places that matter.
 *
 * Strings not yet translated fall back to English, which is Moodle's normal
 * behaviour and makes a partial pack usable rather than broken.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedlanguages'] = 'Tillatte innholdsspråk';
$string['allowedlanguages_desc'] = 'Innholdsspråkene som tilbys når et videodiktat opprettes eller redigeres. Ikke velg noen for å tilby hele språklisten. En aktivitet beholder det lagrede språket sitt selv om du fjerner det herfra senere.';
$string['allowtranscriptdownload'] = 'Deltakernes nedlasting av transkripsjonen';
$string['allowtranscriptdownload_help'] = 'Når dette er slått på, kan deltakere laste ned arbeidsarket til transkripsjonen med hvert hull skjult som PDF, Word, OpenDocument eller tekst.

Det er slått av som standard. Undervisere med tillatelse kan alltid laste ned transkripsjonen, uansett denne innstillingen.';
$string['allowtranscriptdownload_label'] = 'Deltakere kan laste ned arbeidsarket';
$string['attemptlimit'] = 'Tillatte forsøk';
$string['attemptlimit_help'] = 'Hvor mange forsøk hver deltaker kan starte. Hvert startet forsøk teller, også et avbrutt. Karakteren er det beste fullførte forsøket.

Ubegrenset passer for øving. For en vurdert aktivitet bør du begrense forsøkene og vurdere å frigi løsningen først etter det siste.';
$string['attemptlimit_unlimited'] = 'Ubegrenset';
$string['cli_decommission_aborted'] = 'Avbrutt, ingenting ble registrert.';
$string['cli_decommission_blocked'] = 'Fjerningen av de gamle dataene fra versjon 1 er blokkert:';
$string['cli_decommission_checkonly'] = 'Bare kontroll, ingenting ble registrert.';
$string['cli_decommission_confirm'] = 'Godkjenne fjerningen? Neste oppgradering av denne utvidelsen fjerner da de gamle dataene fra versjon 1 ugjenkallelig. Skriv "yes" for å fortsette:';
$string['cli_decommission_help'] = 'Fjern de gamle dataene fra versjon 1 av mod_elang.

Dette skriptet registrerer bare beslutningen. Tabellene elang_cues, elang_users,
elang_help, elang_check og kolonnen elang.options fjernes av neste
oppgradering av denne utvidelsen, og bare hvis ingenting blokkerer den da.

Options:
  --check    Vis hva som er igjen og hva som blokkerer fjerningen; registrer ingenting.
  --approve  Registrer godkjenningen hvis ingenting blokkerer.
  --yes      Ikke spør (med --approve).
  --revoke   Trekk tilbake en registrert godkjenning.
  -h, --help Denne hjelpen.';
$string['cli_decommission_left'] = 'Gamle strukturer fra versjon 1 på dette nettstedet: {$a}';
$string['cli_decommission_noadmin'] = 'Fant ingen administratorkonto for nettstedet. Godkjenningen registreres på en administrator, så ingenting ble registrert.';
$string['cli_decommission_noapproval'] = 'Ingen godkjenning var registrert.';
$string['cli_decommission_orphans'] = 'Gamle rader fra aktiviteter som ikke lenger finnes (fjernes sammen med tabellene sine): {$a}';
$string['cli_migrate_aborted'] = 'Avbrutt, ingenting ble satt i kø.';
$string['cli_migrate_badblocksize'] = '--blocksize må være et positivt heltall.';
$string['cli_migrate_confirm'] = 'Dette setter en bakgrunnsoppgave i kø som skriver nye versjon 2-data for aktivitetene nevnt ovenfor (aktiviteter per oppgavekjøring: {$a}). Tabellene fra versjon 1 og elang.options røres ikke. Skriv "yes" for å fortsette:';
$string['cli_migrate_dryrun'] = 'Bare prøvekjøring, ingenting ble skrevet. Kjør på nytt med --execute for å migrere.';
$string['cli_migrate_entry'] = 'Aktivitet {$a->id} «{$a->name}»: segmenter: {$a->cues}, hull: {$a->gaps}, deltakere: {$a->learners}, vurderingsalgoritme: {$a->algorithm}';
$string['cli_migrate_help'] = 'Migrer versjon 1-aktivitetene i mod_elang til versjon 2.

Options:
  --dry-run        Vis hva som ville blitt migrert; skriv ingenting.
  --execute        Sett migreringens bakgrunnsoppgave i kø.
  --blocksize=<n>  Aktiviteter per oppgavekjøring (standard: {$a}; bare med --execute).
  --yes            Ikke spør (bare med --execute).
  -h, --help       Denne hjelpen.

Nøyaktig én av --dry-run eller --execute er påkrevd.';
$string['cli_migrate_pending'] = 'Versjon 1-aktiviteter som venter på migrering: {$a}';
$string['cli_migrate_queued'] = 'Migreringsoppgaven er satt i kø. Den kjøres ved neste cron-kjøring (php admin/cli/cron.php), eller straks via: php admin/cli/adhoc_task.php --execute';
$string['completiondetail_completionfinishattempt'] = 'Fullføre et forsøk';
$string['completionfinishattempt'] = 'Deltakeren må fullføre et forsøk';
$string['cuepausemode'] = 'Pause ved slutten av en undertekst';
$string['cuepausemode_auto'] = 'Automatisk';
$string['cuepausemode_help'] = 'Om mediet stopper ved slutten av en undertekst.

* Automatisk — avspillingen fortsetter og stopper bare ved slutten av en undertekst så lenge det arbeides med akkurat den underteksten, altså etter et klikk på den eller på ett av hullene dens, eller når tastaturfokus står i ett av dem.
* Stopp ved hver ubesvart undertekst — avspillingen stopper ved slutten av hver undertekst som fortsatt har et tomt hull, og venter på å bli satt i gang igjen.
* Stopp aldri — avspillingen går til slutten av mediet.

Ingen av de to første stopper ved en undertekst der alle hullene er fylt ut: det er ferdig arbeid, og en stopp der ville kreve et tastetrykk uten virkning. Det betyr også at en andre gjennomgang av en øvelse bare stopper der noe fortsatt mangler.';
$string['cuepausemode_nostop'] = 'Stopp aldri';
$string['cuepausemode_stop'] = 'Stopp ved hver ubesvart undertekst';
$string['decommission_blocker_pending'] = 'Versjon 1-aktiviteter som ennå ikke er migrert: {$a->count} (ID-er: {$a->examples})';
$string['decommission_blocker_queued'] = 'En migreringsoppgave for versjon 1 står i kø eller kjører.';
$string['decommission_blocker_stalesignoff'] = 'Godkjente aktiviteter der kilden fra versjon 1 eller den migrerte versjonen er endret etter godkjenningen: {$a->count} (ID-er: {$a->examples})';
$string['decommission_blocker_unapproved'] = 'Migrerte aktiviteter som ennå ikke er godkjent: {$a->count} (ID-er: {$a->examples})';
$string['decommission_blocker_unclassified'] = 'Aktiviteter med gamle rader fra versjon 1, men uten registrert opprinnelse: {$a->count} (ID-er: {$a->examples})';
$string['decommission_blocker_unreviewedsignoff'] = 'Godkjente aktiviteter uten lagret gjennomgangsdigest (godkjenningen ble aldri avstemt mot en gjennomgang): {$a->count} (ID-er: {$a->examples})';
$string['editor_addcue'] = 'Legg til segment';
$string['editor_addgap'] = 'Lag et hull fra markeringen';
$string['editor_addhint'] = 'Legg til hint';
$string['editor_addvariant'] = 'Legg til variant';
$string['editor_advanced'] = 'Avanserte innstillinger';
$string['editor_algoexact'] = 'Nøyaktig treff';
$string['editor_algorithm'] = 'Sammenligning av svar';
$string['editor_algowordrecognized'] = 'Godta nærliggende svar';
$string['editor_answers'] = 'Godtatte varianter';
$string['editor_autosaved'] = 'Alle endringer er lagret.';
$string['editor_autosaveerror'] = 'Automatisk lagring mislyktes — bruk Lagre for å prøve på nytt.';
$string['editor_captureend'] = 'Sett slutten fra avspillingen';
$string['editor_capturestart'] = 'Sett starten fra avspillingen';
$string['editor_createdraft'] = 'Opprett et nytt utkast';
$string['editor_cueactions'] = 'Handlinger for segmentet';
$string['editor_cuecount'] = 'Segmenter: {$a}';
$string['editor_cuenotsaved'] = 'Ikke lagret';
$string['editor_currentmedia'] = 'Gjeldende medium:';
$string['editor_deletecue'] = 'Slett segment';
$string['editor_deletegap'] = 'Slett hull';
$string['editor_emptytranscript'] = '(ingen tekst ennå)';
$string['editor_endtime'] = 'Sluttidspunkt';
$string['editor_formatsubrip'] = 'SubRip (.srt)';
$string['editor_formatwebvtt'] = 'WebVTT (.vtt)';
$string['editor_gapcount'] = 'Hull: {$a}';
$string['editor_gaphasalternatives'] = 'har godtatte varianter';
$string['editor_gaphashints'] = 'har hint';
$string['editor_gapmode_exact'] = 'nøyaktig treff';
$string['editor_gapmode_wordrecognized'] = 'nære svar godtas';
$string['editor_gaprange'] = 'Hullets plassering (tegn)';
$string['editor_gaprangevalue'] = 'Hullets plassering (tegn): {$a->start}–{$a->end}';
$string['editor_gapunplaceable_outofrange'] = 'Dette hullet ligger utenfor teksten og kan ikke vises på plassen sin.';
$string['editor_gapunplaceable_overlap'] = 'Dette hullet overlapper et annet og kan ikke vises på plassen sin.';
$string['editor_gotomedia'] = 'Gå til Medier';
$string['editor_heading'] = 'Rediger undertekster og hull';
$string['editor_hints'] = 'Hint';
$string['editor_hinttext'] = 'Hinttekst';
$string['editor_hinttype'] = 'Type';
$string['editor_hinttype_firstletter'] = 'Første bokstav';
$string['editor_hinttype_partial'] = 'Delvis';
$string['editor_hinttype_solution'] = 'Løsning';
$string['editor_hinttype_text'] = 'Fritekst';
$string['editor_hinttype_translation'] = 'Oversettelse';
$string['editor_hinttype_wordlength'] = 'Ordlengde';
$string['editor_import'] = 'Importer undertekster';
$string['editor_importappend'] = 'Legg til i eksisterende segmenter';
$string['editor_importapply'] = 'Importer';
$string['editor_importcancel'] = 'Avbryt';
$string['editor_importcheck'] = 'Kontroller innholdet';
$string['editor_importchecking'] = 'Kontrollerer…';
$string['editor_importcuecount'] = 'Funne segmenter';
$string['editor_importduration'] = 'Varighet';
$string['editor_importedcues'] = 'Importerte segmenter: {$a}';
$string['editor_importfilehint'] = 'Velg en WebVTT-fil (.vtt) eller SubRip-fil (.srt) med undertekster.';
$string['editor_importformat'] = 'Format';
$string['editor_importfromfile'] = 'Last opp en fil';
$string['editor_importfromtext'] = 'Lim inn tekst';
$string['editor_importgapcount'] = 'Funne hull';
$string['editor_importhint'] = 'Lim inn WebVTT- eller SubRip-innhold, og importer det som segmenter.';
$string['editor_importparseerror'] = 'Dette innholdet kunne ikke leses som WebVTT eller SubRip.';
$string['editor_importpastedtext'] = 'Innlimt tekst';
$string['editor_importreaderror'] = 'Filen kunne ikke leses.';
$string['editor_importready'] = 'Klar til import';
$string['editor_importreplace'] = 'Erstatt alle segmenter';
$string['editor_importreplacedcues'] = 'Segmenter erstattet; nylig importerte: {$a}';
$string['editor_importsource'] = 'Kilde';
$string['editor_importsummary'] = 'Hva som ble funnet';
$string['editor_importtoolarge'] = 'Denne filen er {$a->size}; importen godtar høyst {$a->max}.';
$string['editor_importwrongtype'] = 'Velg en undertekstfil ({$a}).';
$string['editor_insertafter'] = 'Sett inn segment etter';
$string['editor_insertbefore'] = 'Sett inn segment før';
$string['editor_invalidtime'] = 'Oppgi et tidspunkt som mm:ss.SSS, for eksempel 01:05.400.';
$string['editor_linkurl'] = 'Lenke til oppslag';
$string['editor_linkurl_help'] = 'Vises ved siden av hullet som et sted å slå opp ordet. La feltet stå tomt hvis det ikke skal være noen lenke.';
$string['editor_loaderror'] = 'Redigeringsverktøyet kunne ikke lastes. Last inn siden på nytt.';
$string['editor_loaderrorreason'] = 'Redigeringsverktøyet kunne ikke lastes: {$a}';
$string['editor_loading'] = 'Laster redigeringsverktøyet…';
$string['editor_maxlength'] = 'Største lengde';
$string['editor_maxlength_help'] = 'Begrenser hvor mye en deltaker kan skrive. 0 betyr ingen grense.';
$string['editor_media'] = 'Medier';
$string['editor_mediafile'] = 'Opplastet fil';
$string['editor_mediakind'] = 'Medietype';
$string['editor_medianone'] = 'Ingen';
$string['editor_mediaprovider'] = 'Leverandør';
$string['editor_mediaproviderref'] = 'Leverandørens referanse';
$string['editor_mediaproviderrefhint'] = 'Video-ID eller lenke i en vanlig form (f.eks. youtu.be/…).';
$string['editor_mediasaved'] = 'Mediet er lagret.';
$string['editor_mediaurl'] = 'Direkte medie-URL';
$string['editor_nocues'] = 'Ingen segmenter ennå. Legg til ett, eller importer undertekster.';
$string['editor_nocueselected'] = 'Velg et segment fra listen for å redigere det.';
$string['editor_nocuesmatch'] = 'Ingen segmenter passer til dette søket.';
$string['editor_nodraftnotice'] = 'Det finnes ikke noe utkast å redigere. Et nytt utkast starter som en kopi av den publiserte versjonen; elevene ser fortsatt den publiserte versjonen til utkastet publiseres.';
$string['editor_nogaps'] = 'Ingen hull';
$string['editor_nomedia'] = 'ingen';
$string['editor_nomedianotice'] = 'Legg først til video- eller lydfilen under fanen Medier. Undertekstene tidsettes mot mediet, så redigeringsverktøyet trenger det før du kan arbeide med segmenter og hull.';
$string['editor_novideotrack'] = 'Denne nettleseren kan ikke dekode videosporet i dette mediet (bare lyden spilles av); deltakerne ville se et svart bilde. Omkod filen til H.264/MP4 (for eksempel med ffmpeg eller HandBrake), og last den opp på nytt.';
$string['editor_onboardinggaps'] = 'Marker et ord i et segment, og gjør det om til et hull.';
$string['editor_onboardingimport'] = 'Importer WebVTT- eller SubRip-undertekster, eller legg til segmenter manuelt.';
$string['editor_onboardingintro'] = 'Lag en øvelse i tre trinn:';
$string['editor_onboardingmedia'] = 'Velg et medium (opplasting, URL eller leverandør).';
$string['editor_onboardingtitle'] = 'Kom i gang med øvelsen din';
$string['editor_onlywarnings'] = 'Bare segmenter med advarsler';
$string['editor_parsegaps'] = 'Gjenkjenn markører for hull: [ord] lager et hull med hint tillatt, {ord} ett uten.';
$string['editor_penalty'] = 'Fradrag';
$string['editor_poster'] = 'Plakatbilde';
$string['editor_preview'] = 'Forhåndsvisning for deltakeren';
$string['editor_problem_afterduration'] = 'Sluttiden ligger etter slutten av mediet.';
$string['editor_problem_endbeforestart'] = 'Sluttiden er den samme som starttiden eller ligger før den.';
$string['editor_problem_negativestart'] = 'Starttiden ligger før opptaket begynner.';
$string['editor_publish'] = 'Publiser';
$string['editor_publishblocked'] = 'Noen undertekster kan ikke lagres ennå. Rett dem før du publiserer.';
$string['editor_published'] = 'Versjonen er publisert.';
$string['editor_removehint'] = 'Fjern hintet';
$string['editor_removevariant'] = 'Fjern';
$string['editor_repaircue'] = 'Rett sluttiden';
$string['editor_ruleapplied'] = 'Opprettet %count% hull ut fra regelen.';
$string['editor_ruleapply'] = 'Bruk %count% hull';
$string['editor_ruleerror'] = 'Hullene kunne ikke opprettes.';
$string['editor_ruleeverynth'] = 'Hvert n-te ord';
$string['editor_rulefound'] = 'Regelen fant %count% hull.';
$string['editor_rulegenerate'] = 'Opprett hull';
$string['editor_ruleinterval'] = 'Intervall (n)';
$string['editor_ruletype'] = 'Regel for hull';
$string['editor_rulewordlist'] = 'Ord som skal skjules';
$string['editor_rulewords'] = 'Ordliste';
$string['editor_save'] = 'Lagre utkastet';
$string['editor_saved'] = 'Utkastet er lagret.';
$string['editor_savedwithproblems'] = 'Lagret det som kunne lagres; noen undertekster trenger tilsyn.';
$string['editor_saveerror'] = 'Utkastet kunne ikke lagres.';
$string['editor_savemedia'] = 'Lagre mediet';
$string['editor_saving'] = 'Lagrer…';
$string['editor_searchcues'] = 'Søk i segmenter';
$string['editor_selecttext'] = 'Marker først ordet i transkripsjonen som skal skjules.';
$string['editor_sizebytes'] = '{$a} B';
$string['editor_sizekb'] = '{$a} KB';
$string['editor_sizemb'] = '{$a} MB';
$string['editor_solution'] = 'Løsning';
$string['editor_starttime'] = 'Starttidspunkt';
$string['editor_timerange'] = '{$a->start} – {$a->end}';
$string['editor_transcript'] = 'Transkripsjon';
$string['editor_unsaved'] = 'Ulagrede endringer';
$string['editor_uploadmedia'] = 'Last opp mediefiler';
$string['editor_variantisregex'] = 'Behandle {$a} som et regulært uttrykk';
$string['editor_variantmatching'] = 'Hvordan de godtatte variantene sammenlignes';
$string['editor_warnemptysolution'] = 'Et hull uten løsning';
$string['editor_warnnotranscript'] = 'Ingen tekst';
$string['editor_warntiming'] = 'Slutten ligger ikke etter starten';
$string['editor_waveform'] = 'Lydkurve';
$string['elang:addinstance'] = 'Legge til et nytt videodiktat';
$string['elang:attempt'] = 'Gjennomføre et videodiktat';
$string['elang:deleteattempts'] = 'Slette deltakernes forsøk';
$string['elang:exportreports'] = 'Eksportere rapporter med personopplysninger';
$string['elang:exportsolution'] = 'Eksportere den fullstendige transkripsjonen med løsninger';
$string['elang:exporttranscript'] = 'Eksportere arbeidsarket som dokument';
$string['elang:manage'] = 'Opprette og redigere øvingsinnhold';
$string['elang:useregex'] = 'Bruke regulære uttrykk i godtatte svar';
$string['elang:view'] = 'Se et videodiktat';
$string['elang:viewreports'] = 'Se deltakerrapporter';
$string['error_attemptlimitreached'] = 'Du har brukt alle tillatte forsøk i denne aktiviteten (maksimum: {$a}).';
$string['error_attemptnotinprogress'] = 'Dette forsøket pågår ikke lenger.';
$string['error_contentlimit'] = 'Innholdet overskrider en grense ({$a->what}: høyst {$a->limit}).';
$string['error_couldnotobtainlock'] = 'Fikk ikke låst denne operasjonen. Prøv på nytt.';
$string['error_draftchanged'] = 'Utkastet denne siden viste, er i mellomtiden publisert, forkastet eller erstattet. Ingenting ble lagret; siden viser nå gjeldende tilstand.';
$string['error_draftrevisionmismatch'] = 'Dette utkastet er endret siden du lastet det. Last det inn på nytt, og prøv igjen.';
$string['error_duplicatecuekey'] = 'To segmenter deler nøkkelen «{$a}»; hvert segment trenger en unik nøkkel.';
$string['error_duplicategapkey'] = 'To hull i samme segment deler nøkkelen «{$a}»; hvert hull trenger en unik nøkkel.';
$string['error_duplicatehintlevel'] = 'Et hull har to hint på nivå {$a}; hvert nivå må være unikt.';
$string['error_foreigndraftarea'] = 'Opplastingsområdet tilhører ikke deg. Last opp filen på nytt.';
$string['error_gapnotinattemptversion'] = 'Dette hullet hører ikke til øvingsversjonen for dette forsøket.';
$string['error_importnocues'] = 'Fant ingen undertekster i dette innholdet. En WebVTT- eller SubRip-fil har en tidslinje som 00:00:01.000 --> 00:00:04.000 over hver undertekst.';
$string['error_importnotutf8'] = 'Denne filen er ikke gyldig UTF-8. Den er trolig lagret i en eldre tegnkoding — åpne den i et tekstredigeringsprogram, og lagre den på nytt som UTF-8.';
$string['error_importtoolarge'] = 'Denne filen er {$a->size}; importen godtar høyst {$a->max}. En undertekstfil til et undervisningsopptak er langt mindre, så dette er neppe en slik fil.';
$string['error_importtoomanycues'] = 'Undertekster i denne filen: {$a->count}; importen godtar høyst {$a->max}.';
$string['error_invalidattemptlimit'] = 'Velg ett av de tilbudte antallene forsøk.';
$string['error_invalidcuepausemode'] = 'Velg ett av de tilbudte alternativene for pause ved slutten av en undertekst.';
$string['error_invalidcuetime'] = 'Tidene til segmenter må være hele millisekunder mellom 0 og 24 timer.';
$string['error_invalidgradingalgorithm'] = 'Vurderingsalgoritmen «{$a}» er verken exact eller wordrecognized.';
$string['error_invalidhintlevel'] = 'Hintnivåer må være heltall fra 1 til {$a}.';
$string['error_invalidhinttype'] = 'Hinttypen «{$a}» er ikke en av de tillatte typene.';
$string['error_invalidisregex'] = 'Regex-markøren for en variant må være 0 eller 1.';
$string['error_invalidlinkurl'] = 'Lenken til et hull må være en fullstendig adresse som begynner med http:// eller https://.';
$string['error_invalidmaxlength'] = 'Største svarlengde for et hull, i tegn, må ligge mellom 0 og {$a}.';
$string['error_invalidmediaduration'] = 'Medievarigheten må ligge mellom 0 og 86400 sekunder.';
$string['error_invalidmediafile'] = 'Den opplastede filen er ikke en lyd- eller videofil som denne aktiviteten kan spille av.';
$string['error_invalidmediakind'] = 'Den valgte medietypen er ikke file, url eller provider.';
$string['error_invalidmediamime'] = 'Medietypen må være en lyd- eller videotype, for eksempel video/mp4.';
$string['error_invalidpenalty'] = 'Et fradrag for hint må ligge mellom 0 og 1.';
$string['error_invalidposterfile'] = 'Plakaten må være et JPEG-, PNG-, GIF- eller WebP-bilde.';
$string['error_invalidproviderref'] = '«{$a}» er ikke en gjenkjent video-ID eller lenke for denne leverandøren.';
$string['error_invalidregexpattern'] = '«{$a}» er ikke et gyldig regulært uttrykk.';
$string['error_invalidsolutionavailability'] = 'Velg ett av de tilbudte alternativene for når deltakere kan se transkripsjonen med løsninger.';
$string['error_invalidsolutionrelease'] = 'Velg ett av de tilbudte frigivingsvalgene.';
$string['error_invalidsourceurl'] = 'Oppgi en fullstendig adresse som begynner med http:// eller https://, eller en YouTube- eller Vimeo-lenke.';
$string['error_invalidsubtitleposition'] = 'Velg ett av de tilbudte alternativene for hvor undertekstene vises.';
$string['error_invalidtext'] = 'Innholdet inneholder en tom nøkkel eller tekst som ikke er gyldig UTF-8.';
$string['error_invalidv1cuejson'] = 'Dette segmentet fra versjon 1 kunne ikke behandles.';
$string['error_mediacombination'] = 'Det lagrede mediet blander innstillinger for ulike mediearter.';
$string['error_mediafiletoolarge'] = 'Filen er større enn tillatte {$a}.';
$string['error_mediaformstale'] = 'Mediet ble ikke lagret: utkastet er endret et annet sted (en annen fane, redigeringsverktøyet eller en publisering) siden denne siden ble lastet inn. Siden viser nå gjeldende tilstand; kontroller den og lagre på nytt.';
$string['error_negativegapoffset'] = 'Et hulls plassering og lengde kan ikke være negative.';
$string['error_noaccesstoattempt'] = 'Du har ikke tilgang til dette forsøket.';
$string['error_nomorehints'] = 'Det er ingen flere hint for dette hullet.';
$string['error_nopublishedversion'] = 'Denne øvelsen har ennå ikke publisert innhold.';
$string['error_postrequired'] = 'Denne handlingen kan bare utføres med knappen for den på siden.';
$string['error_regextoocostly'] = 'Kontroll av det regulære uttrykket \'{$a}\' kan ta for lang tid. Forenkle det, for eksempel ved å unngå nestede gjentakelser som (a+)+.';
$string['error_responsetoolong'] = 'Svaret ditt er for langt. Største antall tegn for dette hullet: {$a}.';
$string['error_solutionnotavailable'] = 'Transkripsjonen med løsninger er ikke tilgjengelig for deg i denne aktiviteten.';
$string['error_solutionreleasenolimit'] = 'Løsningen kan bare vente på det siste forsøket når antall forsøk er begrenset.';
$string['error_staleattemptstate'] = 'Visningen din av dette forsøket er utdatert. Last inn gjeldende tilstand på nytt, og prøv igjen.';
$string['error_toomanymediafiles'] = 'En versjon kan bare inneholde én mediefil og ett plakatbilde.';
$string['error_transcriptnotavailable'] = 'Det finnes ingen transkripsjon å laste ned i denne aktiviteten.';
$string['error_unknowngaprule'] = 'Ukjent type regel for hull «{$a}».';
$string['error_unknownmediaprovider'] = '«{$a}» er ikke en av de støttede medieleverandørene.';
$string['error_v1alreadyapproved'] = 'Migreringen av aktiviteten {$a} er allerede godkjent.';
$string['error_v1decommissionblocked'] = 'Fjerningen av de gamle dataene fra versjon 1 er blokkert: {$a}';
$string['error_v1digestencoding'] = 'Dataene fra versjon 1 i {$a} kan ikke hashes kanonisk (for eksempel på grunn av ugyldig UTF-8). Ingenting som avhenger av dem, kan verifiseres, godkjennes eller fjernes før dataene er rettet.';
$string['error_v1findingsnotaccepted'] = 'Verifiseringen fant avvik ({$a}). Godkjenn først når du uttrykkelig har akseptert dem som et unntak.';
$string['error_v1lifecyclebusy'] = 'Et annet trinn i migreringen fra versjon 1 kjører akkurat nå. Prøv igjen om et øyeblikk.';
$string['error_v1nolegacydata'] = 'Det er ikke flere gamle data fra versjon 1 på dette nettstedet.';
$string['error_v1notmigrated'] = 'Aktiviteten {$a} er ikke en migrert versjon 1-aktivitet.';
$string['error_v1removalinprogress'] = 'Fjerningen av de gamle dataene fra versjon 1 har startet og er ikke fullført. Godkjenninger, tilbaketrekkinger, migreringer og verifiseringer er først mulige igjen når en oppgradering har fullført fjerningen.';
$string['error_v1removalinterrupted_busy'] = 'mod_elang: fjerningen av de gamle dataene fra versjon 1 har startet, men kan ikke fortsette: et annet trinn i migreringen av versjon 1 kjører nå. Programtilleggsversjonen forblir uendret; kjør oppgraderingen på nytt.';
$string['error_v1removalinterrupted_stale'] = 'mod_elang: fjerningen av de gamle dataene fra versjon 1 har startet, men stoppet før neste trinn fordi noe avviker fra godkjenningen: {$a}. Ingenting mer ble fjernet, og programtilleggsversjonen forblir uendret. Gjenopprett den godkjente tilstanden (eller sikkerhetskopien av databasen) og kjør oppgraderingen på nytt.';
$string['error_v1removalstarted'] = 'Fjerningen av de gamle dataene fra versjon 1 har startet; ingen flere migreringer kan settes i kø.';
$string['error_v1stalereview'] = 'Migreringen av aktiviteten {$a} er endret siden den ble verifisert, eller den er aldri blitt verifisert. Verifiser den på nytt, og gå gjennom det nye resultatet før du godkjenner.';
$string['error_versionnotadraft'] = 'Bare en versjon med status utkast kan redigeres.';
$string['error_versionnotfound'] = 'Denne versjonen av øvelsen finnes ikke lenger.';
$string['error_versionnotpublishable'] = 'Denne versjonen kan ikke publiseres: {$a}';
$string['event_v1decommissionapproved'] = 'Fjerning av gamle data fra versjon 1 godkjent';
$string['event_v1migrationapproved'] = 'Migrering fra versjon 1 godkjent';
$string['export_audienceafterlastattempt'] = 'Deltakere kan laste den ned når de har brukt alle forsøkene sine';
$string['export_audienceaftersubmission'] = 'Deltakere kan laste den ned når de har fullført et forsøk på gjeldende versjon';
$string['export_audiencealways'] = 'Deltakere kan laste den ned når som helst';
$string['export_audiencestaff'] = 'Bare undervisere med tillatelse — ikke tilgjengelig for deltakere';
$string['export_docx'] = 'Last ned som Word (DOCX)';
$string['export_downloadpdf'] = 'Last ned PDF';
$string['export_heading'] = 'Eksporter transkripsjonen';
$string['export_intro'] = 'Last ned transkripsjonen av denne øvelsen i flere formater.';
$string['export_moreformats'] = 'Flere formater';
$string['export_nocontent'] = 'Det finnes ennå ingen publisert transkripsjon å eksportere.';
$string['export_odt'] = 'Last ned som OpenDocument (ODT)';
$string['export_solution'] = 'Transkripsjon med løsninger';
$string['export_solutionhint'] = 'Den fullstendige teksten med løsningen på hvert hull synlig.';
$string['export_text'] = 'Last ned som tekst';
$string['export_versionnote'] = 'Eksportene tar utgangspunkt i den nå publiserte versjonen av denne øvelsen.';
$string['export_worksheet'] = 'Arbeidsark (hull skjult)';
$string['export_worksheethint'] = 'Teksten med hvert hull skjult. Klar til å deles ut som deltakermateriell.';
$string['filearea_media'] = 'Medier';
$string['filearea_poster'] = 'Plakatbilde';
$string['gradingheading'] = 'Vurdering av svar';
$string['gradingriskwarning'] = 'Hvis deltakere kan få løsningen mens de fortsatt har forsøk igjen, kan de forbedre karakteren med løsningen for hånden, fordi karakteren er det beste fullførte forsøket. For en vurdert aktivitet bør du begrense forsøkene og frigi løsningen først etter det siste tillatte forsøket; for øving er dette meningen.';
$string['import_badtiming'] = 'Tidslinjen kunne ikke leses: {$a}';
$string['import_emptytranscript'] = 'Et segment uten tekst ble hoppet over.';
$string['import_warnlinetoolong'] = 'Blokk {$a->block} ble hoppet over: en av linjene er lengre enn en undertekstlinje kan være (største antall tegn: {$a->max}).';
$string['jarothreshold'] = 'Likhetsterskel';
$string['jarothreshold_help'] = 'For hull satt til «Godta nærliggende svar» er dette den minste Jaro-likheten mellom det forventede og det innskrevne svaret. Verdien 1 krever nøyaktig treff etter den språkspesifikke normaliseringen; lavere verdier godtar stadig mer avvikende skrivemåter.';
$string['jarothresholdrange'] = 'Terskelen må ligge mellom 0 og 1.';
$string['language'] = 'Innholdets språk';
$string['language_help'] = 'Velg språket for innholdet i øvelsen. Det styrer hvordan svar sammenlignes, blant annet store og små bokstaver og translitterasjon. Velg «Generisk (ikke angitt)» hvis ingen språkspesifikk behandling skal brukes. Nye innholdsversjoner tar utgangspunkt i denne innstillingen.';
$string['language_none'] = 'Generisk (ikke angitt)';
$string['limitname_answers'] = 'godkjente svar per hull';
$string['limitname_characters'] = 'tegn';
$string['limitname_contentchars'] = 'tegn tekst i hele versjonen';
$string['limitname_cues'] = 'undertekster';
$string['limitname_gaps'] = 'hull';
$string['limitname_gapspercue'] = 'hull per undertekst';
$string['limitname_hints'] = 'hint per hull';
$string['limitname_regexanswers'] = 'svar som regulært uttrykk i hele versjonen';
$string['limitname_totalanswers'] = 'godtatte svar i hele versjonen';
$string['limitname_totalhints'] = 'hint i hele versjonen';
$string['media_cuenote'] = 'Eksisterende undertekster og hull beholdes når du bytter medium. Tidene deres justeres ikke, så kontroller dem etterpå i redigeringsverktøyet.';
$string['media_current'] = 'Gjeldende medium';
$string['media_heading'] = 'Medier';
$string['media_intro'] = 'Velg videoen eller lyden denne øvelsen bygger på. Undertekstene tidsettes mot den, så dette kommer først.';
$string['media_none'] = 'Det er ennå ikke satt noe medium for denne øvelsen.';
$string['media_othersource'] = 'Annen kilde';
$string['media_providerhint'] = 'Gjenkjente leverandører: {$a}. Enhver annen adresse brukes som direkte medie-URL.';
$string['media_sourceurl'] = 'Medie-URL';
$string['media_sourceurl_help'] = 'Lim inn adressen til en video i stedet for å laste opp en fil — en YouTube- eller Vimeo-lenke, eller den direkte adressen til en mediefil.

En adresse som oppgis her, erstatter en opplastet fil. La den stå tom for å bruke opplastingen ovenfor.

En leverandørvideo spilles av i leverandørens egen ramme, som ikke melder fra om avspillingstiden. En slik øvelse viser alltid undertekstene under mediet og stopper aldri ved slutten av en undertekst.

**Hvor dataene havner.** En YouTube- eller Vimeo-ramme kobler hver deltakers nettleser til det selskapet, som dermed mottar IP-adressen og enhetsopplysningene. Som standard spør øvelsen først. Har institusjonen din en egen medieserver — Opencast, Panopto, Kaltura eller liknende — lim heller inn filens direkte adresse derfra: den behandles som en vanlig medie-URL, beholder undertekstplasseringen og pauseinnstillingen du har valgt, og ingen tredjepart er involvert.';
$string['migratev1_acceptfindings'] = 'Jeg har gått gjennom avvikene ({$a}) og aksepterer dem som et unntak.';
$string['migratev1_activityheading'] = 'Aktivitet {$a}';
$string['migratev1_activitylabel'] = '{$a->name} (ID {$a->id})';
$string['migratev1_approvalheading'] = 'Migrert, venter på kontroll';
$string['migratev1_approvebutton'] = 'Godkjenn denne migreringen';
$string['migratev1_approved'] = 'Videodiktatet {$a} er merket som godkjent.';
$string['migratev1_colactivity'] = 'Aktivitet';
$string['migratev1_colalgorithm'] = 'Vurderingsalgoritme';
$string['migratev1_colcues'] = 'Segmenter';
$string['migratev1_colgaps'] = 'Hull';
$string['migratev1_colissues'] = 'Problemer';
$string['migratev1_collearners'] = 'Deltakere';
$string['migratev1_confirmdecommission'] = 'Godkjenne fjerning av de gamle tabellene fra versjon 1 og elang.options? Neste oppgradering av denne utvidelsen fjerner dem ugjenkallelig; inntil da kan godkjenningen trekkes tilbake. Gamle rader fra aktiviteter som ikke lenger finnes, fjernet sammen med tabellene sine: {$a}.';
$string['migratev1_confirmmigrate'] = 'Dette setter en bakgrunnsoppgave i kø som skriver versjon 2-data for hver aktivitet nevnt ovenfor. Tabellene fra versjon 1 og elang.options røres ikke. Fortsette?';
$string['migratev1_decommissionapproved'] = 'Fjerningen av de gamle dataene fra versjon 1 er godkjent. Den utføres av neste oppgradering av denne utvidelsen.';
$string['migratev1_decommissionblocked'] = 'Fjerningen av de gamle dataene fra versjon 1 er fortsatt blokkert; se listen nedenfor.';
$string['migratev1_decommissionblockedintro'] = 'Fjerningen av de gamle dataene fra versjon 1 er blokkert inntil:';
$string['migratev1_decommissionbutton'] = 'Godkjenn fjerning av de gamle dataene fra versjon 1';
$string['migratev1_decommissioned'] = 'De gamle dataene fra versjon 1 ble fjernet {$a}.';
$string['migratev1_decommissionheading'] = 'Fjern gamle data fra versjon 1';
$string['migratev1_decommissionintent'] = 'En oppgradering stoppet under fjerning av {$a}. Kjør oppgraderingen på nytt: den fullfører dette trinnet hvis ingenting annet er endret, og stopper ellers uten å fjerne noe.';
$string['migratev1_decommissionprogress'] = 'Allerede fjernet av en avbrutt oppgradering: {$a}. Kjør oppgraderingen på nytt for å fullføre.';
$string['migratev1_decommissionready'] = 'Alle versjon 1-aktiviteter er migrert og godkjent. Du kan godkjenne fjerning av de gamle tabellene fra versjon 1 og elang.options; neste oppgradering av denne utvidelsen utfører det ugjenkallelig.';
$string['migratev1_decommissionrevokebutton'] = 'Trekk tilbake godkjenningen';
$string['migratev1_decommissionrevoked'] = 'Godkjenningen til å fjerne de gamle dataene fra versjon 1 er trukket tilbake.';
$string['migratev1_decommissionscheduled'] = 'Fjerning godkjent {$a}. Den utføres av neste oppgradering av denne utvidelsen.';
$string['migratev1_decommissionstale'] = 'Fjerning godkjent {$a}, men mengden versjon 1-aktiviteter er endret siden. Godkjenningen blir ikke utført; trekk den tilbake og godkjenn på nytt.';
$string['migratev1_heading'] = 'Migrer aktiviteter fra versjon 1';
$string['migratev1_invalidlink'] = 'segment-ID {$a->cueid}, hull {$a->position}: {$a->url}';
$string['migratev1_legacyleft'] = 'Gamle strukturer fra versjon 1 på dette nettstedet: {$a}';
$string['migratev1_migratebutton'] = 'Migrer disse aktivitetene';
$string['migratev1_noissues'] = 'Ingen';
$string['migratev1_nonepending'] = 'Ingen aktiviteter fra versjon 1 venter på migrering.';
$string['migratev1_nonependingapproval'] = 'Ingen migrerte aktiviteter venter på kontroll.';
$string['migratev1_notablespresent'] = 'Det ble ikke funnet gamle tabeller fra versjon 1 på dette nettstedet. Det er ingenting å migrere.';
$string['migratev1_notverified'] = 'Ikke verifisert ennå.';
$string['migratev1_orphanedcue'] = 'id_user={$a->userid} id_cue={$a->cueid} (ikke noe tilsvarende migrert segment)';
$string['migratev1_orphanedgap'] = 'id_user={$a->userid} id_cue={$a->cueid} position={$a->position} (ikke noe tilsvarende migrert hull)';
$string['migratev1_parseerror'] = 'segment-ID {$a->cueid} (nummer {$a->number}): {$a->message}';
$string['migratev1_parseerrorcount'] = 'Segmenter som ikke kunne behandles: {$a}';
$string['migratev1_pendingheading'] = 'Ennå ikke migrert';
$string['migratev1_queued'] = 'Migreringsoppgaven er satt i kø. Den kjøres ved neste cron-kjøring, eller straks via admin/cli/adhoc_task.php --execute.';
$string['migratev1_reviewstale'] = 'Migreringen er endret siden siste verifisering. Verifiser den på nytt før du godkjenner.';
$string['migratev1_verified'] = 'Migreringen av aktiviteten {$a} er verifisert. Gå gjennom resultatet nedenfor.';
$string['migratev1_verifiedclean'] = 'Kontrollert: de migrerte dataene stemmer med kilden fra versjon 1 uten avvik.';
$string['migratev1_verifieddiscrepancies'] = 'Kontrollen fant avvik fra kilden i versjon 1: {$a}';
$string['migratev1_verifybutton'] = 'Verifiser';
$string['migratev1_verifyfailed'] = 'Denne aktiviteten kunne ikke kontrolleres: {$a}';
$string['modulename'] = 'Videodiktat';
$string['modulename_help'] = 'Aktiviteten videodiktat lar deltakere fylle ut hull i tidskodede undertekster mens de ser eller lytter til en video.

Undervisere importerer en WebVTT- eller SubRip-undertekstfil, merker ord eller uttrykk som hull og stiller inn hvor strengt svar sammenlignes. Deltakerne arbeider seg gjennom transkripsjonen segment for segment, ber om hint med fradrag og får tilbakemelding med én gang.';
$string['modulenameplural'] = 'Videodiktater';
$string['nav_exportshort'] = 'Eksport';
$string['nav_media'] = 'Medier';
$string['nav_reports'] = 'Forsøk';
$string['nav_subtitles'] = 'Undertekster og hull';
$string['noinstances'] = 'Det finnes ingen videodiktater i dette kurset.';
$string['overview_attempts'] = 'Forsøk';
$string['playbackheading'] = 'Avspilling og undertekster';
$string['playbackoverlayhint'] = 'En undertekst lagt over bildet viser bare den underteksten som spilles akkurat nå, så avspillingen stopper alltid ved slutten av en undertekst som fortsatt har hull å fylle. Det er ingenting å velge her.';
$string['playbackproviderhint'] = 'En YouTube- eller Vimeo-video spilles av av leverandøren i leverandørens egen ramme, som ikke melder fra om avspillingstiden. En slik øvelse viser alltid undertekstene under mediet og stopper aldri ved slutten av en undertekst, uansett hva som velges ovenfor. Opplastede filer og direkte medie-URL-er følger begge innstillingene.';
$string['player_check'] = 'Kontroller svaret';
$string['player_consentaccept'] = 'Last videoen fra {$a}';
$string['player_consentdetail'] = 'Når videoen spilles av, kobler nettleseren din seg til {$a}. {$a} mottar IP-adressen din og opplysninger om enheten din, og kan lese informasjonskapsler som allerede er satt. Ingenting sendes før du velger å laste videoen.';
$string['player_consentheading'] = 'Denne videoen leveres av {$a}';
$string['player_exitfullscreen'] = 'Avslutt fullskjerm';
$string['player_finish'] = 'Fullfør forsøket';
$string['player_finished'] = 'Forsøket er fullført. Poengsum: %score%%';
$string['player_finishincomplete'] = 'Tomme hull igjen: {$a}. Fullføre forsøket likevel?';
$string['player_fullscreen'] = 'Fullskjerm';
$string['player_gaplabel'] = 'Hull %gap%';
$string['player_gaplink'] = 'Åpne lenken';
$string['player_gaplinkfor'] = 'Åpne lenken: {$a}';
$string['player_hint'] = 'Vis et hint';
$string['player_loaderror'] = 'Øvelsen kunne ikke lastes. Last inn siden på nytt.';
$string['player_loading'] = 'Laster øvelsen…';
$string['player_nocontent'] = 'Det er ennå ikke publisert noe øvingsinnhold. Prøv igjen senere.';
$string['player_novideotrack'] = 'Nettleseren din kan ikke vise videosporet i dette mediet; lyden spilles av likevel. Gi beskjed til underviseren din.';
$string['player_outdatedattempt'] = 'Denne øvelsen er oppdatert etter at du begynte på dette forsøket. Du fortsetter på det tidligere innholdet; fullfør dette forsøket for å arbeide med den oppdaterte øvelsen neste gang.';
$string['player_progress'] = 'Besvarte hull: {$a->done} av {$a->total}';
$string['player_ready'] = 'Øvelsen er klar.';
$string['player_scorelabel'] = 'Poengsum: %score%%';
$string['player_stateaccepted'] = 'Godtatt';
$string['player_statecorrect'] = 'Riktig';
$string['player_statehinted'] = 'Hint brukt';
$string['player_statehintedwith'] = 'Hint brukt: {$a}';
$string['player_stateincorrect'] = 'Feil';
$string['player_submitfailed'] = 'Svaret ditt kunne ikke lagres. Prøv på nytt.';
$string['player_transcriptheading'] = 'Transkripsjon';
$string['pluginadministration'] = 'Administrasjon av videodiktatet';
$string['pluginname'] = 'Videodiktat';
$string['privacy_metadata_elang'] = 'For hver aktivitet registreringen av hvem som godkjente den enveis migreringen av 1.x-innholdet.';
$string['privacy_metadata_elang_attempt'] = 'For hvert forsøk på en øvelse lagrer aktiviteten hvem som gjorde det, når, hvor langt det kom, og hvordan det ble vurdert.';
$string['privacy_metadata_elang_attempt_answeredgaps'] = 'Hvor mange hull deltakeren besvarte i dette forsøket.';
$string['privacy_metadata_elang_attempt_attemptnumber'] = 'Løpenummeret for dette forsøket for brukeren og aktiviteten.';
$string['privacy_metadata_elang_attempt_correctgaps'] = 'Hvor mange hull som ble godtatt som riktige i dette forsøket.';
$string['privacy_metadata_elang_attempt_exactgaps'] = 'Hvor mange hull som ble besvart med nøyaktig tegntreff i dette forsøket.';
$string['privacy_metadata_elang_attempt_hintedgaps'] = 'Hvor mange hull deltakeren ba om hint til i dette forsøket.';
$string['privacy_metadata_elang_attempt_score'] = 'Poengsummen som ble oppnådd i dette forsøket.';
$string['privacy_metadata_elang_attempt_state'] = 'Om forsøket pågår, er fullført eller forlatt.';
$string['privacy_metadata_elang_attempt_timefinish'] = 'Tidspunktet da forsøket ble fullført.';
$string['privacy_metadata_elang_attempt_timemodified'] = 'Tidspunktet for siste oppdatering av forsøket.';
$string['privacy_metadata_elang_attempt_timestart'] = 'Tidspunktet da forsøket ble påbegynt.';
$string['privacy_metadata_elang_attempt_totalgaps'] = 'Det samlede antallet hull i øvingsversjonen dette forsøket hører til.';
$string['privacy_metadata_elang_attempt_userid'] = 'ID-en til brukeren som gjorde forsøket.';
$string['privacy_metadata_elang_attempt_versionid'] = 'Øvingsversjonen forsøket ble gjort mot.';
$string['privacy_metadata_elang_check'] = 'På et nettsted oppgradert fra versjon 1: svarene versjon 1 kontrollerte, til de gamle dataene fjernes. De ble lagret uten elevens ID og kan ikke knyttes til en person.';
$string['privacy_metadata_elang_check_user'] = 'Teksten en elev skrev.';
$string['privacy_metadata_elang_migrationapproveduserid'] = 'Brukeren som godkjente migreringen av denne aktiviteten fra mod_elang 1.x. Lagres slik at godkjenningen fortsatt kan spores.';
$string['privacy_metadata_elang_response'] = 'For hvert hull en deltaker besvarer innenfor et forsøk, lagrer aktiviteten svarteksten og hvordan den ble vurdert.';
$string['privacy_metadata_elang_response_accepted'] = 'Om svaret ble godtatt som riktig for dette hullet.';
$string['privacy_metadata_elang_response_hintlevel'] = 'Det høyeste hintnivået deltakeren fikk se for dette hullet.';
$string['privacy_metadata_elang_response_responsetext'] = 'Teksten deltakeren skrev i dette hullet.';
$string['privacy_metadata_elang_response_resultstate'] = 'Klassifiseringen vurderingen ga dette svaret (nøyaktig, ord gjenkjent, feil eller tomt).';
$string['privacy_metadata_elang_response_score'] = 'Poengene dette svaret bidro med, etter et eventuelt fradrag for hint.';
$string['privacy_metadata_elang_response_timecreated'] = 'Tidspunktet da dette svaret ble sendt inn første gang.';
$string['privacy_metadata_elang_response_timemodified'] = 'Tidspunktet for siste oppdatering av dette svaret.';
$string['privacy_metadata_elang_response_tries'] = 'Hvor mange ganger deltakeren sendte inn et svar på dette hullet.';
$string['privacy_metadata_elang_users'] = 'På et nettsted oppgradert fra versjon 1: hver elevs siste fremdrift i versjon 1, lagret til de gamle dataene fjernes etter migreringen.';
$string['privacy_metadata_elang_users_id_user'] = 'Eleven.';
$string['privacy_metadata_elang_users_json'] = 'Hva eleven sist skrev i hullene i et segment, og om hjelp ble brukt.';
$string['privacy_metadata_elang_version'] = 'For hver innholdsversjon lagrer aktiviteten hvilken bruker som sist endret den.';
$string['privacy_metadata_elang_version_usermodified'] = 'Brukeren som sist endret denne innholdsversjonen. Lagres for å kunne spore hvem som har redigert øvingsinnholdet.';
$string['privacy_metadata_v1decommissionapproval'] = 'Godkjenningen for hele nettstedet til å fjerne dataene fra versjon 1, lagret til fjerningen er utført.';
$string['privacy_metadata_v1decommissionapproval_value'] = 'Administratoren som godkjente fjerningen, og når.';
$string['privacy_provider_externallink'] = 'Når en øvelse bygger på en YouTube- eller Vimeo-video, kobler deltakerens nettleser seg til den leverandøren når øvelsen åpnes. Tillegget sender ingenting selv, men forbindelsen skyldes aktiviteten. Om det i det hele tatt skjer, avhenger av nettstedets innstilling for samtykke til leverandører og av at deltakeren sier ja.';
$string['privacy_provider_ipaddress'] = 'IP-adressen deltakerens nettleser kobler til fra.';
$string['privacy_provider_useragent'] = 'Nettleser- og enhetsopplysningene nettleseren sender.';
$string['provider_vimeo'] = 'Vimeo';
$string['provider_youtube'] = 'YouTube';
$string['providerconsent'] = 'Spør før YouTube eller Vimeo bygges inn';
$string['providerconsent_desc'] = 'Øvelser som bygger på en YouTube- eller Vimeo-video, viser en melding i stedet for videoen og bygger den først inn etter at deltakeren har sagt ja. Uten dette mottar leverandøren deltakerens IP-adresse og nettleseropplysninger så snart siden åpnes — før noen trykker på avspilling. Slå det bare av hvis institusjonen din innhenter dette samtykket et annet sted.';
$string['report_actions'] = 'Handlinger';
$string['report_answered'] = 'Besvart';
$string['report_attemptnumber'] = 'Forsøk';
$string['report_back'] = 'Tilbake til alle forsøk';
$string['report_correct'] = 'Riktige';
$string['report_countpercent'] = '{$a->count} ({$a->percent} %)';
$string['report_delete'] = 'Slett';
$string['report_deleteconfirm'] = 'Slette dette forsøket og alle svarene permanent? Det kan ikke angres.';
$string['report_deleted'] = 'Forsøket er slettet.';
$string['report_exact'] = 'Nøyaktige';
$string['report_export'] = 'Eksporter';
$string['report_filterany'] = 'Alle';
$string['report_filterapply'] = 'Bruk filtre';
$string['report_filterattempt'] = 'Forsøksnummer';
$string['report_filterfrom'] = 'Påbegynt fra';
$string['report_filterrangeerror'] = 'Slutten av perioden ligger før starten.';
$string['report_filterreset'] = 'Tøm filtre';
$string['report_filterstate'] = 'Status';
$string['report_filterto'] = 'Påbegynt til og med';
$string['report_filteruser'] = 'Deltaker';
$string['report_finished'] = 'Fullførte';
$string['report_fraction'] = '{$a->part} / {$a->total}';
$string['report_heading'] = 'Forsøk';
$string['report_hinted'] = 'Med hint';
$string['report_hints'] = 'Hintnivå';
$string['report_kpianswered'] = 'Besvart';
$string['report_kpiattempts'] = 'Viste forsøk';
$string['report_kpiaverage'] = 'Gjennomsnittlig poengsum (fullførte)';
$string['report_kpicorrect'] = 'Godtatte';
$string['report_kpiexact'] = 'Helt riktige';
$string['report_kpifinished'] = 'Fullførte';
$string['report_kpihinted'] = 'Brukte hint';
$string['report_kpihintedgaps'] = 'Trengte hint';
$string['report_noattempts'] = 'Ingen forsøk ennå.';
$string['report_nogaps'] = 'Versjonen dette forsøket ble gjort på, har ingen hull.';
$string['report_nomatchingattempts'] = 'Ingen forsøk passer til disse filtrene.';
$string['report_noresponse'] = 'Ikke besvart';
$string['report_noscope'] = 'Du er ikke medlem av noen gruppe der du har lov til å se forsøkene i denne aktiviteten, så ingen forsøk vises.';
$string['report_response'] = 'Svar';
$string['report_result_empty'] = 'Tomt';
$string['report_result_exact'] = 'Nøyaktig';
$string['report_result_incorrect'] = 'Feil';
$string['report_result_wordrecognized'] = 'Gjenkjent';
$string['report_score'] = 'Poengsum';
$string['report_solution'] = 'Løsning';
$string['report_started'] = 'Påbegynt';
$string['report_state'] = 'Status';
$string['report_state_abandoned'] = 'Forlatt';
$string['report_state_finished'] = 'Fullført';
$string['report_state_inprogress'] = 'Pågår';
$string['report_tries'] = 'Svarforsøk';
$string['report_user'] = 'Deltaker';
$string['report_view'] = 'Vis';
$string['reports'] = 'Rapporter';
$string['resetattempts'] = 'Slett alle deltakeres forsøk og svar';
$string['restore_learnerdataskipped'] = 'Elevposter som ikke ble gjenopprettet: {$a->count}. {$a->reason}';
$string['restore_reason_content'] = 'Innholdet bryter innholdsreglene (grenser, tider, posisjoner, fradrag eller regulære uttrykk).';
$string['restore_reason_duplicatekey'] = 'Innholdet inneholder en duplisert segmentnøkkel, hullnøkkel eller et duplisert hintnivå.';
$string['restore_reason_extradraft'] = 'En aktivitet kan bare ha ett utkast.';
$string['restore_reason_foreigngap'] = 'Det besvarte hullet hører ikke til forsøkets versjon.';
$string['restore_reason_inconsistentattempt'] = 'Forsøkets tellere stemmer ikke med versjonen.';
$string['restore_reason_media'] = 'Mediet oppfyller ikke reglene for medier.';
$string['restore_reason_notpublishable'] = 'Versjonen er merket som publisert, men kan ikke publiseres.';
$string['restore_reason_regex'] = 'Innholdet bruker svar med regulære uttrykk, som du ikke har lov til å bruke i denne aktiviteten.';
$string['restore_reason_structure'] = 'Dataene er feilformet.';
$string['restore_reason_unmappeduser'] = 'Eleven er ikke med i gjenopprettingen.';
$string['restore_reason_unmappedversion'] = 'Øvingsversjonen til forsøket ble ikke gjenopprettet.';
$string['restore_scalemissing'] = 'Skalaen som brukes til å vurdere «{$a}», er ikke med i sikkerhetskopien. Aktiviteten ble gjenopprettet uten vurdering; velg en karaktertype i innstillingene.';
$string['restore_unpublished'] = 'Aktiviteten «{$a}» ble gjenopprettet uten en publisert versjon. Elevene ser den så snart en versjon publiseres.';
$string['restore_versionrejected'] = 'Versjon {$a->version} ble ikke gjenopprettet. {$a->reason}';
$string['solutionavailability'] = 'Transkripsjon med løsninger for deltakere';
$string['solutionavailability_aftersubmission'] = 'Når forsøket er fullført';
$string['solutionavailability_always'] = 'Når som helst';
$string['solutionavailability_help'] = 'Når deltakere kan laste ned den fullstendige transkripsjonen med løsningen på hvert hull synlig.

* Aldri — bare undervisere kan laste den ned.
* Når forsøket er fullført — en deltaker kan laste den ned så snart vedkommende har fullført et forsøk på gjeldende versjon av øvelsen; se også «Frigi løsningen etter».
* Når som helst — en deltaker kan laste den ned også før svarene gis.

Undervisere med tillatelse kan alltid laste den ned, uansett denne innstillingen.';
$string['solutionavailability_never'] = 'Aldri';
$string['solutionrelease'] = 'Frigi løsningen etter';
$string['solutionrelease_final'] = 'Det siste tillatte forsøket';
$string['solutionrelease_finished'] = 'Ethvert fullført forsøk';
$string['solutionrelease_help'] = 'Gjelder når deltakere kan få den fullstendige transkripsjonen etter forsøket sitt.

* Ethvert fullført forsøk — så snart en deltaker har fullført et forsøk på gjeldende versjon. Passer for øving: å lese løsningen og prøve igjen er meningen.
* Det siste tillatte forsøket — først når en deltaker har brukt alle tillatte forsøk og ikke har noe i gang, slik at ingen flere kan følge. Passer for vurdering; krever et begrenset antall forsøk.

Et forsøk på en tidligere versjon av øvelsen frigir aldri løsningen til en nyere.';
$string['subplugintype_elangscript'] = 'Skriftbehandler';
$string['subplugintype_elangscript_plural'] = 'Skriftbehandlere';
$string['subtitleposition'] = 'Visning av undertekster';
$string['subtitleposition_below'] = 'Under mediet';
$string['subtitleposition_help'] = 'Hvor de interaktive undertekstene vises.

* Under mediet — hele transkripsjonen står under mediet i sitt eget rulleområde og følger avspillingen.
* I videoen, nederst eller øverst — bare underteksten som spilles akkurat nå, tegnes over mediet.

Et medium med bare lyd har ikke noe bilde å tegne på, og bruker derfor alltid visningen under mediet. Selve innstillingen beholdes og gjelder igjen så snart aktiviteten bruker en video.';
$string['subtitleposition_overlaybottom'] = 'I videoen — nederst';
$string['subtitleposition_overlaytop'] = 'I videoen — øverst';
$string['task_migratev1_block'] = 'Migrerer versjon 1-aktiviteter: i denne kjøringen {$a->block}, ventende totalt {$a->pending}.';
$string['task_migratev1_blockdone'] = 'Blokk fullført: vellykket: {$a->succeeded}, mislyktes: {$a->failed}.';
$string['task_migratev1_failed'] = 'elang {$a->id}: MISLYKTES — {$a->message}';
$string['task_migratev1_migrated'] = 'elang {$a->id}: migrert (segmenter: {$a->cues}, hull: {$a->gaps}, forsøk: {$a->attempts}, svar: {$a->responses}, mediefiler: {$a->media}, plakatbildefiler: {$a->posters}, behandlingsfeil: {$a->parseerrors}, ugyldige lenker: {$a->invalidlinks}, foreldreløse svar: {$a->orphaned})';
$string['task_migratev1_requeued'] = 'Flere aktiviteter venter fortsatt; enda en blokk er satt i kø.';
$string['task_migratev1activities'] = 'Migrer aktiviteter fra versjon 1';
$string['transcriptheading'] = 'Transkripsjon for deltakere';
$string['upgrade_v1approvaladopted'] = 'mod_elang: den pågående fjerningen av de gamle dataene fra versjon 1 binder nå også de migrerte versjonene.';
$string['upgrade_v1notremoved_blocked'] = 'mod_elang: den godkjente fjerningen av de gamle dataene fra versjon 1 ble ikke utført: noe blokkerer den. Se siden for migrering av versjon 1.';
$string['upgrade_v1notremoved_busy'] = 'mod_elang: den godkjente fjerningen av de gamle dataene fra versjon 1 ble ikke utført: et annet trinn i migreringen av versjon 1 kjørte. Den utføres ved neste oppgradering.';
$string['upgrade_v1notremoved_stale'] = 'mod_elang: den godkjente fjerningen av de gamle dataene fra versjon 1 ble ikke utført: endret siden godkjenningen: {$a}. Trekk tilbake godkjenningen og godkjenn på nytt etter en gjennomgang.';
$string['upgrade_v1removed'] = 'mod_elang: gamle data fra versjon 1 fjernet ({$a}).';
$string['upgrade_v1signoffsreview'] = 'mod_elang: godkjenninger av migreringer fra versjon 1 uten gjennomgangsdigest trenger en ny gjennomgang: {$a->count} (ID-er: {$a->ids})';
$string['validate_cueafterend'] = '{$a->where}: slutter ved {$a->endtime} ms, altså etter mediet ({$a->duration} ms). Avspillingen kan aldri nå dit.';
$string['validate_cueendbeforestart'] = '{$a}: slutten ligger ikke etter starten.';
$string['validate_cuewhere'] = 'Segment {$a->sortorder} ({$a->cuekey})';
$string['validate_emptysolution'] = 'Løsningen for {$a} er tom.';
$string['validate_hintlevels'] = 'Hintnivåene for {$a} utgjør ikke en sammenhengende rekke som begynner på 1.';
$string['validate_negativetime'] = '{$a}: starttidspunktet ligger før opptakets begynnelse.';
$string['validate_nocues'] = 'Versjonen har ingen segmenter.';
$string['validate_nogaps'] = 'Versjonen har ingen hull å besvare.';
$string['validate_nonpositivelength'] = 'Lengden i tegn for {$a} må være positiv.';
$string['validate_rangeoutside'] = 'Tegnområdet for {$a} ligger utenfor transkripsjonen sin.';
$string['validate_rangeoverlap'] = 'Tegnområdet for {$a} overlapper et annet hull.';
$string['validate_unknownalgorithm'] = 'Vurderingsalgoritmen «{$a->algorithm}» for {$a->where} gjenkjennes ikke.';
$string['validate_where'] = 'hullet {$a->gapkey} i segment {$a->cuekey}';
$string['verify_algorithmmismatch'] = 'Hull {$a->gapkey}: vurderingsalgoritmen er «{$a->actual}», forventet var «{$a->expected}».';
$string['verify_attemptcount'] = 'Antallet migrerte forsøk er {$a->actual}, forventet var {$a->expected} ulike deltakere fra 1.x.';
$string['verify_jarothreshold'] = 'Terskelen for sammenligning av svar er {$a->actual}, forventet var {$a->expected}.';
$string['verify_missingattempt'] = 'Bruker {$a}: et migrert forsøk var forventet, men ingen ble funnet.';
$string['verify_missingcue'] = 'Segment {$a}: det migrerte segmentet mangler.';
$string['verify_missinggap'] = 'Hull {$a}: det migrerte hullet mangler.';
$string['verify_missinghint'] = 'Hull {$a}: versjon 1 tillot hjelp her, men ingen hint ble migrert.';
$string['verify_nosource'] = 'Kilderadene fra versjon 1 for denne aktiviteten finnes ikke lenger, så ingenting kunne sammenlignes.';
$string['verify_orphancue'] = 'Segment {$a}: fant ikke noe tilsvarende segment fra versjon 1.';
$string['verify_orphangap'] = 'Hull {$a}: fant ikke noe tilsvarende hull fra versjon 1.';
$string['verify_rangemismatch'] = 'Hull {$a}: tegnområdet stemmer ikke med kilden fra versjon 1.';
$string['verify_responsecount'] = 'Bruker {$a->userid}: antallet migrerte svar er {$a->actual}, forventet var {$a->expected}.';
$string['verify_solutionmismatch'] = 'Hull {$a->gapkey}: løsningen er «{$a->actual}», forventet var «{$a->expected}».';
$string['verify_transcriptmismatch'] = 'Segment {$a}: transkripsjonen stemmer ikke med kilden fra versjon 1.';
$string['verify_unexpectedhint'] = 'Hull {$a}: versjon 1 tillot ikke hjelp her, men et hint ble migrert.';
