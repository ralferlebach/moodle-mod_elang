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
 * Greek strings for mod_elang.
 *
 * Not shipped: .gitattributes keeps every language pack except English out of
 * the release archive. This file exists to be uploaded to AMOS, where the
 * translator community owns it from then on.
 *
 * Terminology follows the existing AMOS translation of mod_elang 1.3.5 so that
 * learners who know the old version meet the same words: Υπότιτλοι for
 * subtitles, κενά for gaps, Βίντεο for video, Άσκηση for exercise. The string
 * ids themselves are new — 2.0 rebuilt the interface — so nothing could be
 * carried over automatically.
 *
 * Strings not yet translated fall back to English, which is Moodle's normal
 * behaviour and makes a partial pack usable rather than broken.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedlanguages'] = 'Επιτρεπόμενες γλώσσες περιεχομένου';
$string['allowedlanguages_desc'] = 'Οι γλώσσες περιεχομένου που προσφέρονται κατά τη δημιουργία ή επεξεργασία μιας βιντεοϋπαγόρευσης. Μην επιλέξετε καμία για να προσφέρεται ολόκληρη η λίστα. Μια δραστηριότητα διατηρεί την αποθηκευμένη γλώσσα της ακόμη κι αν την αφαιρέσετε αργότερα από εδώ.';
$string['allowtranscriptdownload'] = 'Λήψη απομαγνητοφώνησης από τους μαθητές';
$string['allowtranscriptdownload_help'] = 'Όταν είναι ενεργό, οι μαθητές μπορούν να κατεβάσουν το φύλλο εργασίας της απομαγνητοφώνησης, με κρυμμένο κάθε κενό, ως αρχείο PDF, Word, OpenDocument ή κειμένου.

Είναι ανενεργό από προεπιλογή. Οι διδάσκοντες μπορούν πάντα να κατεβάσουν την απομαγνητοφώνηση, ανεξάρτητα από αυτή τη ρύθμιση.';
$string['allowtranscriptdownload_label'] = 'Οι μαθητές μπορούν να κατεβάσουν το φύλλο εργασίας';
$string['attemptlimit'] = 'Επιτρεπόμενες προσπάθειες';
$string['attemptlimit_help'] = 'Πόσες προσπάθειες μπορεί να ξεκινήσει κάθε μαθητής. Μετράει κάθε προσπάθεια που ξεκίνησε, ακόμη και μια εγκαταλελειμμένη. Ο βαθμός είναι η καλύτερη ολοκληρωμένη προσπάθεια.

Το απεριόριστο ταιριάζει στην εξάσκηση. Σε μια βαθμολογούμενη δραστηριότητα περιορίστε τις προσπάθειες και εξετάστε να διαθέσετε τη λύση μόνο μετά την τελευταία.';
$string['attemptlimit_unlimited'] = 'Απεριόριστες';
$string['cli_decommission_aborted'] = 'Ακυρώθηκε, δεν καταγράφηκε τίποτα.';
$string['cli_decommission_blocked'] = 'Η αφαίρεση των παλαιών δεδομένων της έκδοσης 1 είναι μπλοκαρισμένη:';
$string['cli_decommission_checkonly'] = 'Μόνο έλεγχος, δεν καταγράφηκε τίποτα.';
$string['cli_decommission_confirm'] = 'Έγκριση της αφαίρεσης; Η επόμενη αναβάθμιση αυτού του πρόσθετου θα αφαιρέσει τότε μη αναστρέψιμα τα παλαιά δεδομένα της έκδοσης 1. Πληκτρολογήστε "yes" για να συνεχίσετε:';
$string['cli_decommission_help'] = 'Αφαίρεση των παλαιών δεδομένων της έκδοσης 1 του mod_elang.

Αυτό το σενάριο καταγράφει μόνο την απόφαση. Τους πίνακες elang_cues,
elang_users, elang_help, elang_check και τη στήλη elang.options τους αφαιρεί
η επόμενη αναβάθμιση αυτού του πρόσθετου, και μόνο αν τότε δεν μπλοκάρεται.

Options:
  --check    Εμφάνιση του τι απομένει και του τι μπλοκάρει την αφαίρεση· καμία καταγραφή.
  --approve  Καταγραφή της έγκρισης, αν τίποτα δεν μπλοκάρει.
  --yes      Χωρίς ερώτηση (με --approve).
  --revoke   Ανάκληση μιας καταγεγραμμένης έγκρισης.
  -h, --help Αυτή η βοήθεια.';
$string['cli_decommission_left'] = 'Παλαιές δομές της έκδοσης 1 σε αυτόν τον ιστότοπο: {$a}';
$string['cli_decommission_noadmin'] = 'Δεν βρέθηκε λογαριασμός διαχειριστή του ιστότοπου. Η έγκριση καταγράφεται σε έναν τέτοιο λογαριασμό, οπότε δεν καταγράφηκε τίποτα.';
$string['cli_decommission_noapproval'] = 'Δεν υπήρχε καταγεγραμμένη έγκριση.';
$string['cli_decommission_orphans'] = 'Παλαιές γραμμές δραστηριοτήτων που δεν υπάρχουν πια (αφαιρούνται μαζί με τους πίνακές τους): {$a}';
$string['cli_migrate_aborted'] = 'Ακυρώθηκε, δεν προγραμματίστηκε τίποτα.';
$string['cli_migrate_badblocksize'] = 'Το --blocksize πρέπει να είναι θετικός ακέραιος.';
$string['cli_migrate_confirm'] = 'Αυτό προγραμματίζει μια εργασία παρασκηνίου που γράφει νέα δεδομένα έκδοσης 2 για τις δραστηριότητες που αναφέρονται παραπάνω (δραστηριότητες ανά εκτέλεση εργασίας: {$a}). Οι πίνακες της έκδοσης 1 και το elang.options παραμένουν ανέπαφα. Πληκτρολογήστε "yes" για να συνεχίσετε:';
$string['cli_migrate_dryrun'] = 'Μόνο δοκιμαστική εκτέλεση, δεν γράφτηκε τίποτα. Εκτελέστε ξανά με --execute για τη μεταφορά.';
$string['cli_migrate_entry'] = 'Δραστηριότητα {$a->id} «{$a->name}»: τμήματα: {$a->cues}, κενά: {$a->gaps}, μαθητές: {$a->learners}, αλγόριθμος βαθμολόγησης: {$a->algorithm}';
$string['cli_migrate_help'] = 'Μεταφορά των δραστηριοτήτων της έκδοσης 1 του mod_elang στην έκδοση 2.

Options:
  --dry-run        Εμφάνιση του τι θα μεταφερόταν· καμία εγγραφή.
  --execute        Προγραμματισμός της εργασίας μεταφοράς στο παρασκήνιο.
  --blocksize=<n>  Δραστηριότητες ανά εκτέλεση εργασίας (προεπιλογή: {$a}· μόνο με --execute).
  --yes            Χωρίς ερώτηση (μόνο με --execute).
  -h, --help       Αυτή η βοήθεια.

Απαιτείται ακριβώς ένα από τα --dry-run ή --execute.';
$string['cli_migrate_pending'] = 'Δραστηριότητες της έκδοσης 1 που περιμένουν μεταφορά: {$a}';
$string['cli_migrate_queued'] = 'Η εργασία μεταφοράς προγραμματίστηκε. Εκτελείται στο επόμενο πέρασμα του cron (php admin/cli/cron.php) ή αμέσως μέσω: php admin/cli/adhoc_task.php --execute';
$string['completiondetail_completionfinishattempt'] = 'Ολοκλήρωση προσπάθειας';
$string['completionfinishattempt'] = 'Ο μαθητής πρέπει να ολοκληρώσει μια προσπάθεια';
$string['cuepausemode'] = 'Παύση στα όρια των υπότιτλων';
$string['cuepausemode_auto'] = 'Αυτόματα';
$string['cuepausemode_help'] = 'Αν το μέσο σταματά στο τέλος ενός υπότιτλου.

* Αυτόματα — η αναπαραγωγή συνεχίζεται και σταματά στο τέλος ενός υπότιτλου μόνο όσο δουλεύεται αυτός ο υπότιτλος, δηλαδή μετά από κλικ σε αυτόν ή σε ένα από τα κενά του, ή όταν η εστίαση του πληκτρολογίου βρίσκεται σε ένα από αυτά.
* Παύση σε κάθε αναπάντητο υπότιτλο — η αναπαραγωγή σταματά στο τέλος κάθε υπότιτλου που έχει ακόμη άδειο κενό και περιμένει να συνεχιστεί.
* Ποτέ — η αναπαραγωγή συνεχίζεται ως το τέλος του μέσου.

Καμία από τις δύο πρώτες δεν σταματά σε υπότιτλο του οποίου όλα τα κενά είναι συμπληρωμένα: αυτό είναι τελειωμένη δουλειά, και η παύση εκεί θα ζητούσε ένα πάτημα πλήκτρου χωρίς νόημα. Αυτό σημαίνει επίσης ότι το δεύτερο πέρασμα μιας άσκησης σταματά μόνο εκεί όπου λείπει ακόμη κάτι.';
$string['cuepausemode_nostop'] = 'Ποτέ';
$string['cuepausemode_stop'] = 'Παύση σε κάθε αναπάντητο υπότιτλο';
$string['decommission_blocker_pending'] = 'Δραστηριότητες της έκδοσης 1 που δεν έχουν μεταφερθεί ακόμη: {$a->count} (αναγνωριστικά: {$a->examples})';
$string['decommission_blocker_queued'] = 'Μια εργασία μεταφοράς της έκδοσης 1 βρίσκεται σε αναμονή ή εκτελείται.';
$string['decommission_blocker_stalesignoff'] = 'Εγκεκριμένες δραστηριότητες των οποίων η πηγή της έκδοσης 1 ή η μεταφερμένη έκδοση άλλαξε μετά την έγκριση: {$a->count} (αναγνωριστικά: {$a->examples})';
$string['decommission_blocker_unapproved'] = 'Μεταφερμένες δραστηριότητες που δεν έχουν εγκριθεί ακόμη: {$a->count} (αναγνωριστικά: {$a->examples})';
$string['decommission_blocker_unclassified'] = 'Δραστηριότητες με παλιές γραμμές της έκδοσης 1 αλλά χωρίς καταγεγραμμένη προέλευση: {$a->count} (αναγνωριστικά: {$a->examples})';
$string['decommission_blocker_unreviewedsignoff'] = 'Εγκεκριμένες δραστηριότητες χωρίς αποθηκευμένη σύνοψη ελέγχου (η έγκριση δεν συγκρίθηκε ποτέ με έλεγχο): {$a->count} (αναγνωριστικά: {$a->examples})';
$string['editor_addcue'] = 'Προσθήκη τμήματος';
$string['editor_addgap'] = 'Δημιουργία κενού από την επιλογή';
$string['editor_addhint'] = 'Προσθήκη υπόδειξης';
$string['editor_addvariant'] = 'Προσθήκη παραλλαγής';
$string['editor_advanced'] = 'Προχωρημένες ρυθμίσεις';
$string['editor_algoexact'] = 'Ακριβής αντιστοίχιση';
$string['editor_algorithm'] = 'Αντιστοίχιση';
$string['editor_algowordrecognized'] = 'Αποδοχή παρόμοιων απαντήσεων';
$string['editor_answers'] = 'Αποδεκτές παραλλαγές';
$string['editor_autosaved'] = 'Όλες οι αλλαγές αποθηκεύτηκαν.';
$string['editor_autosaveerror'] = 'Η αυτόματη αποθήκευση απέτυχε — χρησιμοποιήστε «Αποθήκευση».';
$string['editor_captureend'] = 'Ορισμός λήξης από την αναπαραγωγή';
$string['editor_capturestart'] = 'Ορισμός έναρξης από την αναπαραγωγή';
$string['editor_createdraft'] = 'Δημιουργία νέου προσχεδίου';
$string['editor_cueactions'] = 'Ενέργειες τμήματος';
$string['editor_cuecount'] = 'Τμήματα: {$a}';
$string['editor_cuenotsaved'] = 'Δεν αποθηκεύτηκε';
$string['editor_currentmedia'] = 'Τρέχον μέσο:';
$string['editor_deletecue'] = 'Διαγραφή τμήματος';
$string['editor_deletegap'] = 'Διαγραφή κενού';
$string['editor_emptytranscript'] = '(δεν υπάρχει κείμενο ακόμη)';
$string['editor_endtime'] = 'Λήξη';
$string['editor_formatsubrip'] = 'SubRip (.srt)';
$string['editor_formatwebvtt'] = 'WebVTT (.vtt)';
$string['editor_gapcount'] = 'Κενά: {$a}';
$string['editor_gaphasalternatives'] = 'έχει δεκτές παραλλαγές';
$string['editor_gaphashints'] = 'έχει υποδείξεις';
$string['editor_gapmode_exact'] = 'ακριβής αντιστοιχία';
$string['editor_gapmode_wordrecognized'] = 'γίνονται δεκτές παρόμοιες απαντήσεις';
$string['editor_gaprange'] = 'Θέση κενού (χαρακτήρες)';
$string['editor_gaprangevalue'] = 'Θέση κενού (χαρακτήρες): {$a->start}–{$a->end}';
$string['editor_gapunplaceable_outofrange'] = 'Αυτό το κενό βρίσκεται εκτός του κειμένου και δεν μπορεί να εμφανιστεί στη θέση του.';
$string['editor_gapunplaceable_overlap'] = 'Αυτό το κενό επικαλύπτεται με άλλο και δεν μπορεί να εμφανιστεί στη θέση του.';
$string['editor_gotomedia'] = 'Μετάβαση στα Μέσα';
$string['editor_heading'] = 'Επεξεργαστής περιεχομένου άσκησης';
$string['editor_hints'] = 'Υποδείξεις';
$string['editor_hinttext'] = 'Κείμενο υπόδειξης';
$string['editor_hinttype'] = 'Τύπος';
$string['editor_hinttype_firstletter'] = 'Πρώτο γράμμα';
$string['editor_hinttype_partial'] = 'Μερική';
$string['editor_hinttype_solution'] = 'Λύση';
$string['editor_hinttype_text'] = 'Ελεύθερο κείμενο';
$string['editor_hinttype_translation'] = 'Μετάφραση';
$string['editor_hinttype_wordlength'] = 'Μήκος λέξης';
$string['editor_import'] = 'Εισαγωγή υπότιτλων';
$string['editor_importappend'] = 'Προσθήκη στα υπάρχοντα τμήματα';
$string['editor_importapply'] = 'Εισαγωγή';
$string['editor_importcancel'] = 'Ακύρωση';
$string['editor_importcheck'] = 'Έλεγχος περιεχομένου';
$string['editor_importchecking'] = 'Γίνεται έλεγχος…';
$string['editor_importcuecount'] = 'Τμήματα που βρέθηκαν';
$string['editor_importduration'] = 'Διάρκεια';
$string['editor_importedcues'] = 'Τμήματα που εισήχθησαν: {$a}';
$string['editor_importfilehint'] = 'Επιλέξτε αρχείο WebVTT (.vtt) ή SubRip (.srt) με υπότιτλους.';
$string['editor_importformat'] = 'Μορφότυπος';
$string['editor_importfromfile'] = 'Μεταφόρτωση αρχείου';
$string['editor_importfromtext'] = 'Επικόλληση κειμένου';
$string['editor_importgapcount'] = 'Κενά που βρέθηκαν';
$string['editor_importhint'] = 'Επικολλήστε περιεχόμενο WebVTT ή SubRip και εισαγάγετέ το ως τμήματα.';
$string['editor_importparseerror'] = 'Το περιεχόμενο δεν διαβάστηκε ως WebVTT ή SubRip.';
$string['editor_importpastedtext'] = 'Επικολλημένο κείμενο';
$string['editor_importreaderror'] = 'Το αρχείο δεν μπόρεσε να διαβαστεί.';
$string['editor_importready'] = 'Έτοιμο για εισαγωγή';
$string['editor_importreplace'] = 'Αντικατάσταση όλων των τμημάτων';
$string['editor_importreplacedcues'] = 'Τα τμήματα αντικαταστάθηκαν· νέα εισαγωγή: {$a}';
$string['editor_importsource'] = 'Πηγή';
$string['editor_importsummary'] = 'Τι βρέθηκε';
$string['editor_importtoolarge'] = 'Το αρχείο είναι {$a->size}· η εισαγωγή δέχεται το πολύ {$a->max}.';
$string['editor_importwrongtype'] = 'Επιλέξτε αρχείο υπότιτλων ({$a}).';
$string['editor_insertafter'] = 'Εισαγωγή τμήματος μετά';
$string['editor_insertbefore'] = 'Εισαγωγή τμήματος πριν';
$string['editor_invalidtime'] = 'Δώστε χρόνο ως mm:ss.SSS, για παράδειγμα 01:05.400.';
$string['editor_linkurl'] = 'Σύνδεσμος αναφοράς';
$string['editor_linkurl_help'] = 'Εμφανίζεται δίπλα στο κενό ως σημείο αναζήτησης της λέξης. Αφήστε το κενό για κανέναν σύνδεσμο.';
$string['editor_loaderror'] = 'Ο επεξεργαστής δεν φορτώθηκε. Επαναφορτώστε τη σελίδα.';
$string['editor_loaderrorreason'] = 'Ο επεξεργαστής δεν φορτώθηκε: {$a}';
$string['editor_loading'] = 'Φόρτωση επεξεργαστή…';
$string['editor_maxlength'] = 'Μέγιστο μήκος';
$string['editor_maxlength_help'] = 'Περιορίζει πόσα μπορεί να πληκτρολογήσει ο μαθητής. Το 0 σημαίνει χωρίς όριο.';
$string['editor_media'] = 'Μέσα';
$string['editor_mediafile'] = 'Μεταφορτωμένο αρχείο';
$string['editor_mediakind'] = 'Τύπος μέσου';
$string['editor_medianone'] = 'Κανένα';
$string['editor_mediaprovider'] = 'Πάροχος';
$string['editor_mediaproviderref'] = 'Αναφορά παρόχου';
$string['editor_mediaproviderrefhint'] = 'Αναγνωριστικό ή σύνδεσμος βίντεο σε οποιαδήποτε συνήθη μορφή (π.χ. youtu.be/…).';
$string['editor_mediasaved'] = 'Το μέσο αποθηκεύτηκε.';
$string['editor_mediaurl'] = 'Άμεσος σύνδεσμος';
$string['editor_nocues'] = 'Δεν υπάρχουν τμήματα ακόμη. Προσθέστε ένα ή εισαγάγετε υπότιτλους.';
$string['editor_nocueselected'] = 'Επιλέξτε ένα τμήμα από τη λίστα για επεξεργασία.';
$string['editor_nocuesmatch'] = 'Κανένα τμήμα δεν ταιριάζει σε αυτή την αναζήτηση.';
$string['editor_nodraftnotice'] = 'Δεν υπάρχει προσχέδιο για επεξεργασία. Ένα νέο προσχέδιο ξεκινά ως αντίγραφο της δημοσιευμένης έκδοσης· οι εκπαιδευόμενοι συνεχίζουν να βλέπουν τη δημοσιευμένη έκδοση μέχρι να δημοσιευτεί το προσχέδιο.';
$string['editor_nogaps'] = 'Χωρίς κενά';
$string['editor_nomedia'] = 'κανένα';
$string['editor_nomedianotice'] = 'Προσθέστε πρώτα το αρχείο βίντεο ή ήχου στην καρτέλα Μέσα. Οι υπότιτλοι χρονίζονται πάνω στο μέσο, οπότε ο επεξεργαστής το χρειάζεται πριν δουλέψετε με τμήματα και κενά.';
$string['editor_novideotrack'] = 'Αυτό το πρόγραμμα περιήγησης δεν μπορεί να αποκωδικοποιήσει το κανάλι βίντεο αυτού του μέσου (παίζει μόνο ο ήχος)· οι μαθητές θα έβλεπαν μαύρη εικόνα. Επανακωδικοποιήστε το αρχείο ως H.264/MP4 (π.χ. με ffmpeg ή HandBrake) και ανεβάστε το ξανά.';
$string['editor_onboardinggaps'] = 'Επιλέξτε μια λέξη σε ένα τμήμα και ορίστε την ως κενό.';
$string['editor_onboardingimport'] = 'Εισαγάγετε υπότιτλους WebVTT/SubRip ή προσθέστε τμήματα χειροκίνητα.';
$string['editor_onboardingintro'] = 'Δημιουργήστε μια άσκηση σε τρία βήματα:';
$string['editor_onboardingmedia'] = 'Επιλέξτε μέσο (μεταφόρτωση, σύνδεσμο ή πάροχο).';
$string['editor_onboardingtitle'] = 'Ξεκινήστε την άσκησή σας';
$string['editor_onlywarnings'] = 'Μόνο τμήματα με προειδοποιήσεις';
$string['editor_parsegaps'] = 'Αναγνώριση σημαδιών κενού: το [λέξη] δημιουργεί κενό με υποδείξεις, το {λέξη} χωρίς.';
$string['editor_penalty'] = 'Ποινή';
$string['editor_poster'] = 'Εικόνα αφίσας';
$string['editor_preview'] = 'Προεπισκόπηση μαθητή';
$string['editor_problem_afterduration'] = 'Η λήξη έπεται του τέλους του μέσου.';
$string['editor_problem_endbeforestart'] = 'Η λήξη συμπίπτει με την έναρξη ή προηγείται.';
$string['editor_problem_negativestart'] = 'Η έναρξη προηγείται της αρχής της εγγραφής.';
$string['editor_publish'] = 'Δημοσίευση';
$string['editor_publishblocked'] = 'Ορισμένοι υπότιτλοι δεν μπορούν ακόμη να αποθηκευτούν. Διορθώστε τους πριν τη δημοσίευση.';
$string['editor_published'] = 'Η έκδοση δημοσιεύτηκε.';
$string['editor_removehint'] = 'Αφαίρεση υπόδειξης';
$string['editor_removevariant'] = 'Αφαίρεση';
$string['editor_repaircue'] = 'Διόρθωση λήξης';
$string['editor_ruleapplied'] = 'Δημιουργήθηκαν %count% κενά από τον κανόνα.';
$string['editor_ruleapply'] = 'Εφαρμογή %count% κενών';
$string['editor_ruleerror'] = 'Τα κενά δεν μπόρεσαν να δημιουργηθούν.';
$string['editor_ruleeverynth'] = 'Κάθε ν-οστή λέξη';
$string['editor_rulefound'] = 'Ο κανόνας βρήκε %count% κενά.';
$string['editor_rulegenerate'] = 'Δημιουργία κενών';
$string['editor_ruleinterval'] = 'Βήμα (ν)';
$string['editor_ruletype'] = 'Κανόνας κενών';
$string['editor_rulewordlist'] = 'Λέξεις προς απόκρυψη';
$string['editor_rulewords'] = 'Λίστα λέξεων';
$string['editor_save'] = 'Αποθήκευση προσχεδίου';
$string['editor_saved'] = 'Το προσχέδιο αποθηκεύτηκε.';
$string['editor_savedwithproblems'] = 'Αποθηκεύτηκε ό,τι μπορούσε· ορισμένοι υπότιτλοι χρειάζονται προσοχή.';
$string['editor_saveerror'] = 'Το προσχέδιο δεν αποθηκεύτηκε.';
$string['editor_savemedia'] = 'Αποθήκευση μέσου';
$string['editor_saving'] = 'Αποθήκευση…';
$string['editor_searchcues'] = 'Αναζήτηση τμημάτων';
$string['editor_selecttext'] = 'Επιλέξτε πρώτα τη λέξη που θα αποκρυφτεί στο κείμενο.';
$string['editor_sizebytes'] = '{$a} B';
$string['editor_sizekb'] = '{$a} KB';
$string['editor_sizemb'] = '{$a} MB';
$string['editor_solution'] = 'Λύση';
$string['editor_starttime'] = 'Έναρξη';
$string['editor_timerange'] = '{$a->start} – {$a->end}';
$string['editor_transcript'] = 'Απομαγνητοφώνηση';
$string['editor_unsaved'] = 'Μη αποθηκευμένες αλλαγές';
$string['editor_uploadmedia'] = 'Μεταφόρτωση αρχείων μέσων';
$string['editor_variantisregex'] = 'Χρήση του {$a} ως κανονική έκφραση';
$string['editor_variantmatching'] = 'Πώς αντιστοιχίζονται οι αποδεκτές παραλλαγές';
$string['editor_warnemptysolution'] = 'Κενό χωρίς λύση';
$string['editor_warnnotranscript'] = 'Χωρίς κείμενο';
$string['editor_warntiming'] = 'Η λήξη δεν είναι μετά την έναρξη';
$string['editor_waveform'] = 'Κυματομορφή ήχου';
$string['elang:addinstance'] = 'Προσθήκη νέας βιντεοϋπαγόρευσης';
$string['elang:attempt'] = 'Εκτέλεση βιντεοϋπαγόρευσης';
$string['elang:deleteattempts'] = 'Διαγραφή προσπαθειών μαθητών';
$string['elang:exportreports'] = 'Εξαγωγή αναφορών με προσωπικά δεδομένα';
$string['elang:exportsolution'] = 'Εξαγωγή πλήρους κειμένου λύσης';
$string['elang:exporttranscript'] = 'Εξαγωγή φύλλου εργασίας ως εγγράφου';
$string['elang:manage'] = 'Δημιουργία και επεξεργασία περιεχομένου άσκησης';
$string['elang:useregex'] = 'Χρήση κανονικών εκφράσεων στις αποδεκτές απαντήσεις';
$string['elang:view'] = 'Προβολή βιντεοϋπαγόρευσης';
$string['elang:viewreports'] = 'Προβολή αναφορών μαθητών';
$string['error_attemptlimitreached'] = 'Έχετε εξαντλήσει όλες τις επιτρεπόμενες προσπάθειες αυτής της δραστηριότητας (μέγιστο: {$a}).';
$string['error_attemptnotinprogress'] = 'Αυτή η προσπάθεια δεν βρίσκεται πλέον σε εξέλιξη.';
$string['error_contentlimit'] = 'Το περιεχόμενο υπερβαίνει ένα όριο ({$a->what}: το πολύ {$a->limit}).';
$string['error_couldnotobtainlock'] = 'Δεν ήταν δυνατή η δέσμευση κλειδώματος για αυτή την ενέργεια. Δοκιμάστε ξανά.';
$string['error_draftchanged'] = 'Το προσχέδιο που έδειχνε αυτή η σελίδα δημοσιεύτηκε, απορρίφθηκε ή αντικαταστάθηκε στο μεταξύ. Δεν αποθηκεύτηκε τίποτα· η σελίδα δείχνει τώρα την τρέχουσα κατάσταση.';
$string['error_draftrevisionmismatch'] = 'Αυτό το προσχέδιο άλλαξε από τότε που το φορτώσατε. Επαναφορτώστε και δοκιμάστε ξανά.';
$string['error_duplicatecuekey'] = 'Δύο τμήματα μοιράζονται το κλειδί «{$a}»· κάθε τμήμα χρειάζεται μοναδικό κλειδί.';
$string['error_duplicategapkey'] = 'Δύο κενά στο ίδιο τμήμα μοιράζονται το κλειδί «{$a}»· κάθε κενό χρειάζεται μοναδικό κλειδί.';
$string['error_duplicatehintlevel'] = 'Ένα κενό έχει δύο υποδείξεις στο επίπεδο {$a}· κάθε επίπεδο πρέπει να είναι μοναδικό.';
$string['error_foreigndraftarea'] = 'Η περιοχή μεταφόρτωσης δεν σας ανήκει. Μεταφορτώστε ξανά το αρχείο.';
$string['error_gapnotinattemptversion'] = 'Αυτό το κενό δεν ανήκει στην έκδοση της άσκησης αυτής της προσπάθειας.';
$string['error_importnocues'] = 'Δεν διαβάστηκαν υπότιτλοι από αυτό το περιεχόμενο. Ένα αρχείο WebVTT ή SubRip έχει μια γραμμή χρόνου όπως 00:00:01.000 --> 00:00:04.000 πάνω από κάθε υπότιτλο.';
$string['error_importnotutf8'] = 'Αυτό το αρχείο δεν είναι έγκυρο UTF-8. Πιθανότατα αποθηκεύτηκε σε παλαιότερη κωδικοποίηση — ανοίξτε το σε έναν επεξεργαστή κειμένου και αποθηκεύστε το ξανά ως UTF-8.';
$string['error_importtoolarge'] = 'Το αρχείο είναι {$a->size}· η εισαγωγή δέχεται το πολύ {$a->max}. Ένα αρχείο υπότιτλων για ηχογράφηση μαθήματος είναι πολύ μικρότερο, οπότε μάλλον δεν πρόκειται για τέτοιο.';
$string['error_importtoomanycues'] = 'Υπότιτλοι σε αυτό το αρχείο: {$a->count}· η εισαγωγή δέχεται το πολύ {$a->max}.';
$string['error_invalidattemptlimit'] = 'Επιλέξτε έναν από τους προσφερόμενους αριθμούς προσπαθειών.';
$string['error_invalidcuepausemode'] = 'Επιλέξτε μία από τις προσφερόμενες επιλογές για την παύση στα όρια των υπότιτλων.';
$string['error_invalidcuetime'] = 'Οι χρόνοι των τμημάτων πρέπει να είναι ακέραια χιλιοστά του δευτερολέπτου μεταξύ 0 και 24 ωρών.';
$string['error_invalidgradingalgorithm'] = 'Ο αλγόριθμος βαθμολόγησης «{$a}» δεν είναι ούτε exact ούτε wordrecognized.';
$string['error_invalidhintlevel'] = 'Τα επίπεδα υποδείξεων πρέπει να είναι ακέραιοι αριθμοί από 1 έως {$a}.';
$string['error_invalidhinttype'] = 'Ο τύπος υπόδειξης «{$a}» δεν είναι ένας από τους επιτρεπόμενους.';
$string['error_invalidisregex'] = 'Ο δείκτης κανονικής έκφρασης μιας παραλλαγής πρέπει να είναι 0 ή 1.';
$string['error_invalidlinkurl'] = 'Ο σύνδεσμος ενός κενού πρέπει να είναι πλήρης διεύθυνση που ξεκινά με http:// ή https://.';
$string['error_invalidmaxlength'] = 'Το μέγιστο μήκος απάντησης ενός κενού, σε χαρακτήρες, πρέπει να είναι μεταξύ 0 και {$a}.';
$string['error_invalidmediaduration'] = 'Η διάρκεια του μέσου πρέπει να είναι μεταξύ 0 και 86400 δευτερολέπτων.';
$string['error_invalidmediafile'] = 'Το αρχείο που ανέβηκε δεν είναι αρχείο ήχου ή βίντεο που μπορεί να αναπαράγει αυτή η δραστηριότητα.';
$string['error_invalidmediakind'] = 'Ο επιλεγμένος τύπος μέσου δεν είναι file, url ή provider.';
$string['error_invalidmediamime'] = 'Ο τύπος μέσου πρέπει να είναι τύπος ήχου ή βίντεο, όπως video/mp4.';
$string['error_invalidpenalty'] = 'Η ποινή υπόδειξης πρέπει να είναι μεταξύ 0 και 1.';
$string['error_invalidposterfile'] = 'Η αφίσα πρέπει να είναι εικόνα JPEG, PNG, GIF ή WebP.';
$string['error_invalidproviderref'] = 'Το «{$a}» δεν είναι αναγνωρίσιμο αναγνωριστικό ή σύνδεσμος βίντεο για αυτόν τον πάροχο.';
$string['error_invalidregexpattern'] = 'Το «{$a}» δεν είναι έγκυρη κανονική έκφραση.';
$string['error_invalidsolutionavailability'] = 'Επιλέξτε μία από τις προσφερόμενες επιλογές για το πότε οι μαθητές βλέπουν το κείμενο λύσης.';
$string['error_invalidsolutionrelease'] = 'Επιλέξτε μία από τις προσφερόμενες επιλογές διάθεσης.';
$string['error_invalidsourceurl'] = 'Δώστε πλήρη διεύθυνση που ξεκινά με http:// ή https://, ή σύνδεσμο YouTube ή Vimeo.';
$string['error_invalidsubtitleposition'] = 'Επιλέξτε μία από τις προσφερόμενες επιλογές για το πού εμφανίζονται οι υπότιτλοι.';
$string['error_invalidtext'] = 'Το περιεχόμενο περιέχει κενό κλειδί ή κείμενο που δεν είναι έγκυρο UTF-8.';
$string['error_invalidv1cuejson'] = 'Αυτό το τμήμα της έκδοσης 1 δεν μπόρεσε να αναλυθεί.';
$string['error_mediacombination'] = 'Το αποθηκευμένο μέσο αναμειγνύει ρυθμίσεις διαφορετικών ειδών μέσων.';
$string['error_mediafiletoolarge'] = 'Το αρχείο υπερβαίνει το επιτρεπόμενο μέγεθος των {$a}.';
$string['error_mediaformstale'] = 'Το μέσο δεν αποθηκεύτηκε: το προσχέδιο άλλαξε αλλού (άλλη καρτέλα, ο επεξεργαστής ή μια δημοσίευση) από τη φόρτωση αυτής της σελίδας. Η σελίδα δείχνει τώρα την τρέχουσα κατάσταση· ελέγξτε την και αποθηκεύστε ξανά.';
$string['error_negativegapoffset'] = 'Η θέση και το μήκος ενός κενού δεν επιτρέπεται να είναι αρνητικά.';
$string['error_noaccesstoattempt'] = 'Δεν έχετε πρόσβαση σε αυτή την προσπάθεια.';
$string['error_nomorehints'] = 'Δεν υπάρχουν άλλες υποδείξεις για αυτό το κενό.';
$string['error_nopublishedversion'] = 'Αυτή η άσκηση δεν έχει ακόμη δημοσιευμένο περιεχόμενο.';
$string['error_postrequired'] = 'Αυτή η ενέργεια μπορεί να εκτελεστεί μόνο με το κουμπί της στη σελίδα.';
$string['error_regextoocostly'] = 'Ο έλεγχος της κανονικής έκφρασης \'{$a}\' μπορεί να διαρκέσει πολύ. Απλοποιήστε την, για παράδειγμα αποφεύγοντας ένθετες επαναλήψεις όπως (a+)+.';
$string['error_responsetoolong'] = 'Η απάντησή σας είναι πολύ μεγάλη. Μέγιστος αριθμός χαρακτήρων για αυτό το κενό: {$a}.';
$string['error_solutionnotavailable'] = 'Το κείμενο λύσης δεν είναι διαθέσιμο σε εσάς για αυτή τη δραστηριότητα.';
$string['error_solutionreleasenolimit'] = 'Η λύση μπορεί να περιμένει την τελευταία προσπάθεια μόνο όταν ο αριθμός των προσπαθειών είναι περιορισμένος.';
$string['error_staleattemptstate'] = 'Η προβολή αυτής της προσπάθειας δεν είναι ενημερωμένη. Επαναφορτώστε την τρέχουσα κατάσταση και δοκιμάστε ξανά.';
$string['error_toomanymediafiles'] = 'Μια έκδοση μπορεί να περιέχει μόνο ένα αρχείο μέσου και μία εικόνα αφίσας.';
$string['error_transcriptnotavailable'] = 'Δεν υπάρχει διαθέσιμη απομαγνητοφώνηση για λήψη σε αυτή τη δραστηριότητα.';
$string['error_unknowngaprule'] = 'Άγνωστος τύπος κανόνα κενών «{$a}».';
$string['error_unknownmediaprovider'] = 'Το «{$a}» δεν είναι ένας από τους υποστηριζόμενους παρόχους μέσων.';
$string['error_v1alreadyapproved'] = 'Η μεταφορά της δραστηριότητας {$a} έχει ήδη εγκριθεί.';
$string['error_v1decommissionblocked'] = 'Η αφαίρεση των παλαιών δεδομένων της έκδοσης 1 είναι μπλοκαρισμένη: {$a}';
$string['error_v1digestencoding'] = 'Τα δεδομένα της έκδοσης 1 στο {$a} δεν μπορούν να κατακερματιστούν κανονικά (για παράδειγμα λόγω μη έγκυρου UTF-8). Τίποτα που εξαρτάται από αυτά δεν μπορεί να επαληθευτεί, να εγκριθεί ή να αφαιρεθεί μέχρι να διορθωθούν τα δεδομένα.';
$string['error_v1findingsnotaccepted'] = 'Η επαλήθευση βρήκε αποκλίσεις ({$a}). Εγκρίνετε μόνο αφού τις αποδεχτείτε ρητά ως εξαίρεση.';
$string['error_v1lifecyclebusy'] = 'Ένα άλλο βήμα της μεταφοράς της έκδοσης 1 εκτελείται αυτή τη στιγμή. Δοκιμάστε ξανά σε λίγο.';
$string['error_v1nolegacydata'] = 'Δεν έχουν απομείνει παλαιά δεδομένα της έκδοσης 1 σε αυτόν τον ιστότοπο.';
$string['error_v1notmigrated'] = 'Η δραστηριότητα {$a} δεν είναι μεταφερμένη δραστηριότητα της έκδοσης 1.';
$string['error_v1removalinprogress'] = 'Η αφαίρεση των παλιών δεδομένων της έκδοσης 1 έχει ξεκινήσει και δεν έχει ολοκληρωθεί. Εγκρίσεις, ανακλήσεις, μεταφορές και επαληθεύσεις θα είναι ξανά δυνατές μόνο αφού μια αναβάθμιση ολοκληρώσει την αφαίρεση.';
$string['error_v1removalinterrupted_busy'] = 'mod_elang: η αφαίρεση των παλιών δεδομένων της έκδοσης 1 έχει ξεκινήσει αλλά δεν μπορεί να συνεχιστεί: εκτελείται αυτή τη στιγμή άλλο βήμα της μεταφοράς της έκδοσης 1. Η έκδοση του πρόσθετου παραμένει αμετάβλητη· εκτελέστε ξανά την αναβάθμιση.';
$string['error_v1removalinterrupted_stale'] = 'mod_elang: η αφαίρεση των παλιών δεδομένων της έκδοσης 1 έχει ξεκινήσει αλλά σταμάτησε πριν από το επόμενο βήμα, επειδή κάτι διαφέρει από την έγκριση: {$a}. Δεν αφαιρέθηκε τίποτε άλλο και η έκδοση του πρόσθετου παραμένει αμετάβλητη. Επαναφέρετε την εγκεκριμένη κατάσταση (ή το αντίγραφο ασφαλείας της βάσης δεδομένων) και εκτελέστε ξανά την αναβάθμιση.';
$string['error_v1removalstarted'] = 'Η αφαίρεση των παλιών δεδομένων της έκδοσης 1 έχει ξεκινήσει· δεν μπορεί να προγραμματιστεί άλλη μεταφορά.';
$string['error_v1stalereview'] = 'Η μεταφορά της δραστηριότητας {$a} έχει αλλάξει από τότε που επαληθεύτηκε ή δεν επαληθεύτηκε ποτέ. Επαληθεύστε την ξανά και ελέγξτε το νέο αποτέλεσμα πριν την εγκρίνετε.';
$string['error_versionnotadraft'] = 'Μόνο μια έκδοση σε μορφή προσχεδίου μπορεί να επεξεργαστεί.';
$string['error_versionnotfound'] = 'Αυτή η έκδοση της άσκησης δεν υπάρχει πλέον.';
$string['error_versionnotpublishable'] = 'Αυτή η έκδοση δεν μπορεί να δημοσιευτεί: {$a}';
$string['event_v1decommissionapproved'] = 'Εγκρίθηκε η αφαίρεση των παλαιών δεδομένων της έκδοσης 1';
$string['event_v1migrationapproved'] = 'Εγκρίθηκε η μεταφορά της έκδοσης 1';
$string['export_audienceafterlastattempt'] = 'Οι μαθητές μπορούν να το κατεβάσουν αφού εξαντλήσουν όλες τις προσπάθειές τους';
$string['export_audienceaftersubmission'] = 'Οι μαθητές μπορούν να το κατεβάσουν αφού ολοκληρώσουν μια προσπάθεια στην τρέχουσα έκδοση';
$string['export_audiencealways'] = 'Οι μαθητές μπορούν να το κατεβάσουν οποτεδήποτε';
$string['export_audiencestaff'] = 'Μόνο για διδακτικό προσωπικό με δικαίωμα — δεν προσφέρεται στους μαθητές';
$string['export_docx'] = 'Λήψη ως Word (DOCX)';
$string['export_downloadpdf'] = 'Λήψη PDF';
$string['export_heading'] = 'Εξαγωγή απομαγνητοφώνησης';
$string['export_intro'] = 'Κατεβάστε την απομαγνητοφώνηση αυτής της άσκησης σε διάφορες μορφές.';
$string['export_moreformats'] = 'Περισσότερες μορφές';
$string['export_nocontent'] = 'Δεν υπάρχει ακόμη δημοσιευμένη απομαγνητοφώνηση για εξαγωγή.';
$string['export_odt'] = 'Λήψη ως OpenDocument (ODT)';
$string['export_solution'] = 'Κείμενο λύσης';
$string['export_solutionhint'] = 'Το πλήρες κείμενο με εμφανή τη λύση κάθε κενού.';
$string['export_text'] = 'Λήψη ως κείμενο';
$string['export_versionnote'] = 'Οι εξαγωγές βασίζονται στην τρέχουσα δημοσιευμένη έκδοση αυτής της άσκησης.';
$string['export_worksheet'] = 'Φύλλο εργασίας (με κρυμμένα κενά)';
$string['export_worksheethint'] = 'Το κείμενο με κρυμμένο κάθε κενό. Έτοιμο για διανομή ως υλικό μαθητών.';
$string['filearea_media'] = 'Μέσα';
$string['filearea_poster'] = 'Εικόνα αφίσας';
$string['gradingheading'] = 'Βαθμολόγηση απαντήσεων';
$string['gradingriskwarning'] = 'Αν οι μαθητές μπορούν να λάβουν τη λύση ενώ απομένουν ακόμη προσπάθειες, μπορούν να ανεβάσουν τον βαθμό τους έχοντας τη λύση στο χέρι, επειδή ο βαθμός είναι η καλύτερη ολοκληρωμένη προσπάθεια. Σε μια βαθμολογούμενη δραστηριότητα περιορίστε τις προσπάθειες και διαθέστε τη λύση μόνο μετά την τελευταία επιτρεπόμενη· στην εξάσκηση αυτό είναι επιδιωκόμενο.';
$string['import_badtiming'] = 'Δεν διαβάστηκε η γραμμή χρόνου: {$a}';
$string['import_emptytranscript'] = 'Παραλείφθηκε τμήμα χωρίς κείμενο.';
$string['import_warnlinetoolong'] = 'Το μπλοκ {$a->block} παραλείφθηκε: μία από τις γραμμές του είναι μεγαλύτερη από όσο μπορεί να είναι μια γραμμή υπότιτλου (μέγιστος αριθμός χαρακτήρων: {$a->max}).';
$string['jarothreshold'] = 'Κατώφλι ομοιότητας';
$string['jarothreshold_help'] = 'Για τα κενά που είναι ρυθμισμένα σε «Αποδοχή παρόμοιων απαντήσεων», αυτή είναι η ελάχιστη ομοιότητα Jaro ανάμεσα στην αναμενόμενη και στη δοσμένη απάντηση. Η τιμή 1 απαιτεί ακριβή αντιστοιχία μετά την κανονικοποίηση της γλώσσας· χαμηλότερες τιμές δέχονται ολοένα πιο διαφορετικές γραφές.';
$string['jarothresholdrange'] = 'Το κατώφλι πρέπει να είναι μεταξύ 0 και 1.';
$string['language'] = 'Γλώσσα περιεχομένου';
$string['language_help'] = 'Επιλέξτε τη γλώσσα του περιεχομένου της άσκησης. Καθορίζει πώς συγκρίνονται οι απαντήσεις, μεταξύ άλλων τα κεφαλαία και τη μεταγραφή. Επιλέξτε «Γενική (μη καθορισμένη)» αν δεν πρέπει να εφαρμοστεί ειδική ανά γλώσσα επεξεργασία. Οι νέες εκδόσεις περιεχομένου ξεκινούν από αυτή τη ρύθμιση.';
$string['language_none'] = 'Γενική (μη καθορισμένη)';
$string['limitname_answers'] = 'αποδεκτές απαντήσεις ανά κενό';
$string['limitname_characters'] = 'χαρακτήρες';
$string['limitname_contentchars'] = 'χαρακτήρες κειμένου σε ολόκληρη την έκδοση';
$string['limitname_cues'] = 'υπότιτλοι';
$string['limitname_gaps'] = 'κενά';
$string['limitname_gapspercue'] = 'κενά ανά υπότιτλο';
$string['limitname_hints'] = 'υποδείξεις ανά κενό';
$string['limitname_regexanswers'] = 'απαντήσεις με κανονική έκφραση σε ολόκληρη την έκδοση';
$string['limitname_totalanswers'] = 'αποδεκτές απαντήσεις σε ολόκληρη την έκδοση';
$string['limitname_totalhints'] = 'υποδείξεις σε ολόκληρη την έκδοση';
$string['media_cuenote'] = 'Οι υπάρχοντες υπότιτλοι και τα κενά διατηρούνται όταν αλλάζετε το μέσο. Οι χρονισμοί τους δεν προσαρμόζονται, οπότε ελέγξτε τους στον επεξεργαστή μετά.';
$string['media_current'] = 'Τρέχον μέσο';
$string['media_heading'] = 'Μέσα';
$string['media_intro'] = 'Επιλέξτε το βίντεο ή τον ήχο πάνω στον οποίο χτίζεται αυτή η άσκηση. Οι υπότιτλοι χρονίζονται πάνω του, οπότε αυτό έρχεται πρώτο.';
$string['media_none'] = 'Δεν έχει οριστεί ακόμη μέσο για αυτή την άσκηση.';
$string['media_othersource'] = 'Άλλη πηγή';
$string['media_providerhint'] = 'Αναγνωρισμένοι πάροχοι: {$a}. Οποιαδήποτε άλλη διεύθυνση χρησιμοποιείται ως άμεσος σύνδεσμος μέσου.';
$string['media_sourceurl'] = 'Διεύθυνση πηγής';
$string['media_sourceurl_help'] = 'Επικολλήστε τη διεύθυνση ενός βίντεο αντί να μεταφορτώσετε αρχείο — σύνδεσμο YouTube ή Vimeo, ή άμεση διεύθυνση ενός αρχείου μέσου.

Μια διεύθυνση που δίνεται εδώ αντικαθιστά το μεταφορτωμένο αρχείο. Αφήστε την κενή για να χρησιμοποιηθεί η μεταφόρτωση παραπάνω.

Ένα βίντεο παρόχου αναπαράγεται στο δικό του πλαίσιο, το οποίο δεν αναφέρει τον χρόνο αναπαραγωγής. Μια τέτοια άσκηση δείχνει πάντα τους υπότιτλους κάτω από το μέσο και δεν σταματά ποτέ στα όρια των υπότιτλων.

**Πού πηγαίνουν τα δεδομένα.** Ένα πλαίσιο YouTube ή Vimeo συνδέει το πρόγραμμα περιήγησης κάθε μαθητή με την εταιρεία αυτή, η οποία λαμβάνει τη διεύθυνση IP και τα στοιχεία της συσκευής του. Από προεπιλογή η άσκηση ρωτά πριν το κάνει. Αν το ίδρυμά σας διαθέτει δικό του διακομιστή μέσων — Opencast, Panopto, Kaltura ή παρόμοιο — επικολλήστε αντ\' αυτού την άμεση διεύθυνση του αρχείου από εκεί: αντιμετωπίζεται ως απλός σύνδεσμος μέσου, διατηρεί τη θέση υπότιτλων και τη ρύθμιση παύσης που επιλέξατε, και δεν εμπλέκεται τρίτο μέρος.';
$string['migratev1_acceptfindings'] = 'Έλεγξα τις αποκλίσεις ({$a}) και τις αποδέχομαι ως εξαίρεση.';
$string['migratev1_activityheading'] = 'Δραστηριότητα {$a}';
$string['migratev1_activitylabel'] = '{$a->name} (αναγνωριστικό {$a->id})';
$string['migratev1_approvalheading'] = 'Μεταφέρθηκαν, αναμένουν έλεγχο';
$string['migratev1_approvebutton'] = 'Έγκριση αυτής της μεταφοράς';
$string['migratev1_approved'] = 'Η βιντεοϋπαγόρευση {$a} σημειώθηκε ως εγκεκριμένη.';
$string['migratev1_colactivity'] = 'Δραστηριότητα';
$string['migratev1_colalgorithm'] = 'Αλγόριθμος βαθμολόγησης';
$string['migratev1_colcues'] = 'Τμήματα';
$string['migratev1_colgaps'] = 'Κενά';
$string['migratev1_colissues'] = 'Ζητήματα';
$string['migratev1_collearners'] = 'Μαθητές';
$string['migratev1_confirmdecommission'] = 'Έγκριση της αφαίρεσης των παλαιών πινάκων της έκδοσης 1 και του elang.options; Η επόμενη αναβάθμιση αυτού του πρόσθετου θα τους αφαιρέσει μη αναστρέψιμα· μέχρι τότε η έγκριση μπορεί να ανακληθεί. Παλαιές γραμμές δραστηριοτήτων που δεν υπάρχουν πια, που αφαιρούνται μαζί με τους πίνακές τους: {$a}.';
$string['migratev1_confirmmigrate'] = 'Αυτό θα προγραμματίσει εργασία παρασκηνίου που γράφει νέα δεδομένα έκδοσης 2 για κάθε δραστηριότητα παραπάνω. Οι πίνακες της έκδοσης 1 και το elang.options παραμένουν ανέπαφα. Συνέχεια;';
$string['migratev1_decommissionapproved'] = 'Η αφαίρεση των παλαιών δεδομένων της έκδοσης 1 εγκρίθηκε. Θα εκτελεστεί από την επόμενη αναβάθμιση αυτού του πρόσθετου.';
$string['migratev1_decommissionblocked'] = 'Η αφαίρεση των παλαιών δεδομένων της έκδοσης 1 είναι ακόμη μπλοκαρισμένη· δείτε τη λίστα παρακάτω.';
$string['migratev1_decommissionblockedintro'] = 'Η αφαίρεση των παλαιών δεδομένων της έκδοσης 1 είναι μπλοκαρισμένη μέχρι:';
$string['migratev1_decommissionbutton'] = 'Έγκριση της αφαίρεσης των παλαιών δεδομένων της έκδοσης 1';
$string['migratev1_decommissioned'] = 'Τα παλαιά δεδομένα της έκδοσης 1 αφαιρέθηκαν στις {$a}.';
$string['migratev1_decommissionheading'] = 'Αφαίρεση παλαιών δεδομένων της έκδοσης 1';
$string['migratev1_decommissionintent'] = 'Μια αναβάθμιση σταμάτησε κατά την αφαίρεση του {$a}. Εκτελέστε ξανά την αναβάθμιση: θα ολοκληρώσει αυτό το βήμα αν δεν έχει αλλάξει τίποτε άλλο, διαφορετικά θα σταματήσει χωρίς να αφαιρέσει τίποτα.';
$string['migratev1_decommissionprogress'] = 'Έχει ήδη αφαιρεθεί από μια διακοπείσα αναβάθμιση: {$a}. Εκτελέστε ξανά την αναβάθμιση για να ολοκληρωθεί.';
$string['migratev1_decommissionready'] = 'Όλες οι δραστηριότητες της έκδοσης 1 έχουν μεταφερθεί και εγκριθεί. Μπορείτε να εγκρίνετε την αφαίρεση των παλαιών πινάκων της έκδοσης 1 και του elang.options· η επόμενη αναβάθμιση αυτού του πρόσθετου θα την εκτελέσει μη αναστρέψιμα.';
$string['migratev1_decommissionrevokebutton'] = 'Ανάκληση της έγκρισης';
$string['migratev1_decommissionrevoked'] = 'Η έγκριση για την αφαίρεση των παλαιών δεδομένων της έκδοσης 1 ανακλήθηκε.';
$string['migratev1_decommissionscheduled'] = 'Η αφαίρεση εγκρίθηκε στις {$a}. Θα εκτελεστεί από την επόμενη αναβάθμιση αυτού του πρόσθετου.';
$string['migratev1_decommissionstale'] = 'Η αφαίρεση εγκρίθηκε στις {$a}, αλλά το σύνολο των δραστηριοτήτων της έκδοσης 1 έχει αλλάξει από τότε. Η έγκριση δεν θα εκτελεστεί· ανακαλέστε την και εγκρίνετε ξανά.';
$string['migratev1_heading'] = 'Μεταφορά δραστηριοτήτων έκδοσης 1';
$string['migratev1_invalidlink'] = 'αναγνωριστικό τμήματος {$a->cueid}, κενό {$a->position}: {$a->url}';
$string['migratev1_legacyleft'] = 'Παλαιές δομές της έκδοσης 1 σε αυτόν τον ιστότοπο: {$a}';
$string['migratev1_migratebutton'] = 'Μεταφορά αυτών των δραστηριοτήτων';
$string['migratev1_noissues'] = 'Κανένα';
$string['migratev1_nonepending'] = 'Δεν υπάρχουν δραστηριότητες έκδοσης 1 που να αναμένουν μεταφορά.';
$string['migratev1_nonependingapproval'] = 'Δεν υπάρχουν μεταφερμένες δραστηριότητες που να αναμένουν έλεγχο.';
$string['migratev1_notablespresent'] = 'Δεν βρέθηκαν παλαιοί πίνακες της έκδοσης 1 σε αυτόν τον ιστότοπο. Δεν υπάρχει τίποτα προς μεταφορά.';
$string['migratev1_notverified'] = 'Δεν έχει επαληθευτεί ακόμη.';
$string['migratev1_orphanedcue'] = 'id_user={$a->userid} id_cue={$a->cueid} (κανένα αντίστοιχο μεταφερμένο τμήμα)';
$string['migratev1_orphanedgap'] = 'id_user={$a->userid} id_cue={$a->cueid} position={$a->position} (κανένα αντίστοιχο μεταφερμένο κενό)';
$string['migratev1_parseerror'] = 'αναγνωριστικό τμήματος {$a->cueid} (αριθμός {$a->number}): {$a->message}';
$string['migratev1_parseerrorcount'] = 'Τμήματα που δεν αναλύθηκαν: {$a}';
$string['migratev1_pendingheading'] = 'Δεν έχουν μεταφερθεί ακόμη';
$string['migratev1_queued'] = 'Η εργασία μεταφοράς προγραμματίστηκε. Θα εκτελεστεί στο επόμενο πέρασμα του cron ή αμέσως μέσω admin/cli/adhoc_task.php --execute.';
$string['migratev1_reviewstale'] = 'Η μεταφορά έχει αλλάξει από την τελευταία επαλήθευσή της. Επαληθεύστε την ξανά πριν την εγκρίνετε.';
$string['migratev1_verified'] = 'Η μεταφορά της δραστηριότητας {$a} επαληθεύτηκε. Ελέγξτε το αποτέλεσμα παρακάτω.';
$string['migratev1_verifiedclean'] = 'Επαληθεύτηκε: τα μεταφερμένα δεδομένα ταιριάζουν με την πηγή της έκδοσης 1 χωρίς αποκλίσεις.';
$string['migratev1_verifieddiscrepancies'] = 'Η επαλήθευση βρήκε αποκλίσεις σε σχέση με την πηγή της έκδοσης 1: {$a}';
$string['migratev1_verifybutton'] = 'Επαλήθευση';
$string['migratev1_verifyfailed'] = 'Δεν ήταν δυνατή η επαλήθευση αυτής της δραστηριότητας: {$a}';
$string['modulename'] = 'Βιντεοϋπαγόρευση';
$string['modulename_help'] = 'Η δραστηριότητα βιντεοϋπαγόρευσης επιτρέπει στους μαθητές να συμπληρώνουν κενά σε χρονισμένους υπότιτλους ενώ παρακολουθούν ή ακούν ένα βίντεο.

Οι διδάσκοντες εισάγουν ένα αρχείο υπότιτλων WebVTT ή SubRip, ορίζουν λέξεις ή φράσεις ως κενά και ρυθμίζουν πόσο αυστηρά συγκρίνονται οι απαντήσεις. Οι μαθητές δουλεύουν το κείμενο τμήμα προς τμήμα, ζητούν βαθμολογούμενες υποδείξεις και λαμβάνουν άμεση ανατροφοδότηση.';
$string['modulenameplural'] = 'Βιντεοϋπαγορεύσεις';
$string['nav_exportshort'] = 'Εξαγωγή';
$string['nav_media'] = 'Μέσα';
$string['nav_reports'] = 'Προσπάθειες';
$string['nav_subtitles'] = 'Υπότιτλοι και κενά';
$string['noinstances'] = 'Δεν υπάρχουν βιντεοϋπαγορεύσεις σε αυτό το μάθημα.';
$string['overview_attempts'] = 'Προσπάθειες';
$string['playbackheading'] = 'Αναπαραγωγή και υπότιτλοι';
$string['playbackoverlayhint'] = 'Ένας υπότιτλος πάνω στην εικόνα δείχνει μόνο τον υπότιτλο που παίζει εκείνη τη στιγμή, οπότε η αναπαραγωγή σταματά πάντα στο τέλος ενός υπότιτλου που έχει ακόμη κενά προς συμπλήρωση. Δεν υπάρχει επιλογή εδώ.';
$string['playbackproviderhint'] = 'Ένα βίντεο YouTube ή Vimeo αναπαράγεται από τον πάροχο στο δικό του πλαίσιο, το οποίο δεν αναφέρει τον χρόνο αναπαραγωγής. Μια τέτοια άσκηση δείχνει πάντα τους υπότιτλους κάτω από το μέσο και δεν σταματά ποτέ στα όρια των υπότιτλων, ό,τι κι αν επιλεγεί παραπάνω. Τα μεταφορτωμένα αρχεία και οι άμεσοι σύνδεσμοι μέσων τηρούν και τις δύο ρυθμίσεις.';
$string['player_check'] = 'Έλεγχος απάντησης';
$string['player_consentaccept'] = 'Φόρτωση του βίντεο από {$a}';
$string['player_consentdetail'] = 'Η αναπαραγωγή συνδέει το πρόγραμμα περιήγησής σας με το {$a}. Το {$a} λαμβάνει τη διεύθυνση IP σας και πληροφορίες για τη συσκευή σας, και μπορεί να διαβάσει cookies που έχει ήδη θέσει. Τίποτα δεν αποστέλλεται πριν επιλέξετε να φορτώσετε το βίντεο.';
$string['player_consentheading'] = 'Αυτό το βίντεο παρέχεται από {$a}';
$string['player_exitfullscreen'] = 'Έξοδος από πλήρη οθόνη';
$string['player_finish'] = 'Ολοκλήρωση προσπάθειας';
$string['player_finished'] = 'Η προσπάθεια ολοκληρώθηκε. Βαθμός: %score%%';
$string['player_finishincomplete'] = 'Κενά που παραμένουν άδεια: {$a}. Ολοκλήρωση της προσπάθειας ούτως ή άλλως;';
$string['player_fullscreen'] = 'Πλήρης οθόνη';
$string['player_gaplabel'] = 'Κενό %gap%';
$string['player_gaplink'] = 'Άνοιγμα συνδέσμου';
$string['player_gaplinkfor'] = 'Άνοιγμα συνδέσμου: {$a}';
$string['player_hint'] = 'Εμφάνιση υπόδειξης';
$string['player_loaderror'] = 'Η άσκηση δεν φορτώθηκε. Επαναφορτώστε τη σελίδα.';
$string['player_loading'] = 'Φόρτωση άσκησης…';
$string['player_nocontent'] = 'Δεν έχει δημοσιευτεί ακόμη περιεχόμενο άσκησης. Δοκιμάστε αργότερα.';
$string['player_novideotrack'] = 'Το πρόγραμμα περιήγησής σας δεν μπορεί να εμφανίσει το κανάλι βίντεο αυτού του μέσου· ο ήχος θα συνεχίσει να παίζει. Ενημερώστε τον διδάσκοντά σας.';
$string['player_outdatedattempt'] = 'Αυτή η άσκηση ενημερώθηκε αφότου ξεκινήσατε αυτή την προσπάθεια. Συνεχίζετε στο προηγούμενο περιεχόμενο· ολοκληρώστε αυτή την προσπάθεια για να δουλέψετε με την ενημερωμένη άσκηση την επόμενη φορά.';
$string['player_progress'] = 'Απαντημένα κενά: {$a->done} από {$a->total}';
$string['player_ready'] = 'Η άσκηση είναι έτοιμη.';
$string['player_scorelabel'] = 'Βαθμός: %score%%';
$string['player_stateaccepted'] = 'Αποδεκτή';
$string['player_statecorrect'] = 'Σωστή';
$string['player_statehinted'] = 'Χρησιμοποιήθηκε υπόδειξη';
$string['player_statehintedwith'] = 'Χρησιμοποιήθηκε υπόδειξη: {$a}';
$string['player_stateincorrect'] = 'Λανθασμένη';
$string['player_submitfailed'] = 'Η απάντησή σας δεν αποθηκεύτηκε. Δοκιμάστε ξανά.';
$string['player_transcriptheading'] = 'Απομαγνητοφώνηση';
$string['pluginadministration'] = 'Διαχείριση βιντεοϋπαγόρευσης';
$string['pluginname'] = 'Βιντεοϋπαγόρευση';
$string['privacy_metadata_elang'] = 'Για κάθε δραστηριότητα, η καταγραφή του ποιος ενέκρινε τη μονόδρομη μεταφορά του περιεχομένου της από την 1.x.';
$string['privacy_metadata_elang_attempt'] = 'Για κάθε προσπάθεια σε μια άσκηση, η δραστηριότητα αποθηκεύει ποιος την έκανε, πότε, πόσο προχώρησε και πώς βαθμολογήθηκε.';
$string['privacy_metadata_elang_attempt_answeredgaps'] = 'Πόσα κενά απάντησε ο μαθητής σε αυτή την προσπάθεια.';
$string['privacy_metadata_elang_attempt_attemptnumber'] = 'Ο αύξων αριθμός αυτής της προσπάθειας για τον χρήστη και τη δραστηριότητα.';
$string['privacy_metadata_elang_attempt_correctgaps'] = 'Πόσα κενά έγιναν δεκτά ως σωστά σε αυτή την προσπάθεια.';
$string['privacy_metadata_elang_attempt_exactgaps'] = 'Πόσα κενά απαντήθηκαν με απόλυτη αντιστοίχιση χαρακτήρων σε αυτή την προσπάθεια.';
$string['privacy_metadata_elang_attempt_hintedgaps'] = 'Για πόσα κενά ζήτησε ο μαθητής υπόδειξη σε αυτή την προσπάθεια.';
$string['privacy_metadata_elang_attempt_score'] = 'Ο βαθμός που επιτεύχθηκε σε αυτή την προσπάθεια.';
$string['privacy_metadata_elang_attempt_state'] = 'Αν η προσπάθεια είναι σε εξέλιξη, ολοκληρωμένη ή εγκαταλελειμμένη.';
$string['privacy_metadata_elang_attempt_timefinish'] = 'Η ώρα ολοκλήρωσης της προσπάθειας.';
$string['privacy_metadata_elang_attempt_timemodified'] = 'Η ώρα της τελευταίας ενημέρωσης της προσπάθειας.';
$string['privacy_metadata_elang_attempt_timestart'] = 'Η ώρα έναρξης της προσπάθειας.';
$string['privacy_metadata_elang_attempt_totalgaps'] = 'Ο συνολικός αριθμός κενών στην έκδοση της άσκησης αυτής της προσπάθειας.';
$string['privacy_metadata_elang_attempt_userid'] = 'Το αναγνωριστικό του χρήστη που έκανε την προσπάθεια.';
$string['privacy_metadata_elang_attempt_versionid'] = 'Η έκδοση της άσκησης στην οποία έγινε αυτή η προσπάθεια.';
$string['privacy_metadata_elang_check'] = 'Σε ιστότοπο αναβαθμισμένο από την έκδοση 1, οι απαντήσεις που έλεγξε η έκδοση 1, μέχρι να αφαιρεθούν τα παλιά δεδομένα. Αποθηκεύτηκαν χωρίς το αναγνωριστικό του εκπαιδευόμενου και δεν μπορούν να αποδοθούν σε πρόσωπο.';
$string['privacy_metadata_elang_check_user'] = 'Το κείμενο που πληκτρολόγησε ένας εκπαιδευόμενος.';
$string['privacy_metadata_elang_migrationapproveduserid'] = 'Ο χρήστης που ενέκρινε τη μεταφορά αυτής της δραστηριότητας από το mod_elang 1.x. Αποθηκεύεται ώστε η έγκριση να παραμένει ελέγξιμη.';
$string['privacy_metadata_elang_response'] = 'Για κάθε κενό που απαντά ένας μαθητής μέσα σε μια προσπάθεια, η δραστηριότητα αποθηκεύει το κείμενο της απάντησης και τον τρόπο αξιολόγησής της.';
$string['privacy_metadata_elang_response_accepted'] = 'Αν η απάντηση έγινε δεκτή ως σωστή για αυτό το κενό.';
$string['privacy_metadata_elang_response_hintlevel'] = 'Το υψηλότερο επίπεδο υπόδειξης που αποκαλύφθηκε στον μαθητή για αυτό το κενό.';
$string['privacy_metadata_elang_response_responsetext'] = 'Το κείμενο που πληκτρολόγησε ο μαθητής για αυτό το κενό.';
$string['privacy_metadata_elang_response_resultstate'] = 'Η κατηγοριοποίηση που έδωσε ο αξιολογητής σε αυτή την απάντηση (ακριβής, αναγνωρισμένη λέξη, λανθασμένη ή κενή).';
$string['privacy_metadata_elang_response_score'] = 'Οι μονάδες που συνεισέφερε αυτή η απάντηση, μετά από τυχόν ποινή υπόδειξης.';
$string['privacy_metadata_elang_response_timecreated'] = 'Η ώρα της πρώτης υποβολής αυτής της απάντησης.';
$string['privacy_metadata_elang_response_timemodified'] = 'Η ώρα της τελευταίας ενημέρωσης αυτής της απάντησης.';
$string['privacy_metadata_elang_response_tries'] = 'Πόσες φορές υπέβαλε ο μαθητής απάντηση σε αυτό το κενό.';
$string['privacy_metadata_elang_users'] = 'Σε ιστότοπο αναβαθμισμένο από την έκδοση 1, η τελευταία πρόοδος κάθε εκπαιδευόμενου στην έκδοση 1, που διατηρείται μέχρι να αφαιρεθούν τα παλιά δεδομένα μετά τη μεταφορά.';
$string['privacy_metadata_elang_users_id_user'] = 'Ο εκπαιδευόμενος.';
$string['privacy_metadata_elang_users_json'] = 'Τι πληκτρολόγησε τελευταία ο εκπαιδευόμενος στα κενά ενός τμήματος και αν χρησιμοποιήθηκε βοήθεια.';
$string['privacy_metadata_elang_version'] = 'Για κάθε έκδοση περιεχομένου, η δραστηριότητα αποθηκεύει ποιος χρήστης την τροποποίησε τελευταίος.';
$string['privacy_metadata_elang_version_usermodified'] = 'Ο χρήστης που τροποποίησε τελευταίος αυτή την έκδοση περιεχομένου. Αποθηκεύεται για τον έλεγχο του ποιος επεξεργάστηκε το περιεχόμενο.';
$string['privacy_metadata_v1decommissionapproval'] = 'Η έγκριση σε επίπεδο ιστότοπου για την αφαίρεση των δεδομένων της έκδοσης 1, που διατηρείται μέχρι να εκτελεστεί η αφαίρεση.';
$string['privacy_metadata_v1decommissionapproval_value'] = 'Ο διαχειριστής που ενέκρινε την αφαίρεση, και πότε.';
$string['privacy_provider_externallink'] = 'Όταν μια άσκηση βασίζεται σε βίντεο YouTube ή Vimeo, το άνοιγμά της συνδέει το πρόγραμμα περιήγησης του μαθητή με αυτόν τον πάροχο. Το πρόσθετο δεν στέλνει τίποτα από μόνο του, αλλά η σύνδεση προκαλείται από τη δραστηριότητα. Το αν συμβαίνει καθόλου εξαρτάται από τη ρύθμιση του ιστότοπου για τη συγκατάθεση παρόχου και από τη συμφωνία του μαθητή.';
$string['privacy_provider_ipaddress'] = 'Η διεύθυνση IP από την οποία συνδέεται το πρόγραμμα περιήγησης του μαθητή.';
$string['privacy_provider_useragent'] = 'Τα στοιχεία προγράμματος περιήγησης και συσκευής που αποστέλλονται.';
$string['provider_vimeo'] = 'Vimeo';
$string['provider_youtube'] = 'YouTube';
$string['providerconsent'] = 'Ερώτηση πριν την ενσωμάτωση YouTube ή Vimeo';
$string['providerconsent_desc'] = 'Οι ασκήσεις που βασίζονται σε βίντεο YouTube ή Vimeo εμφανίζουν μια ειδοποίηση αντί του βίντεο και το ενσωματώνουν μόνο αφού συμφωνήσει ο μαθητής. Χωρίς αυτό, ο πάροχος λαμβάνει τη διεύθυνση IP και τα στοιχεία προγράμματος περιήγησης του μαθητή μόλις ανοίξει η σελίδα — πριν πατήσει κανείς αναπαραγωγή. Απενεργοποιήστε το μόνο αν το ίδρυμά σας λαμβάνει αυτή τη συγκατάθεση αλλού.';
$string['report_actions'] = 'Ενέργειες';
$string['report_answered'] = 'Απαντήθηκαν';
$string['report_attemptnumber'] = 'Προσπάθεια';
$string['report_back'] = 'Πίσω σε όλες τις προσπάθειες';
$string['report_correct'] = 'Σωστά';
$string['report_countpercent'] = '{$a->count} ({$a->percent}%)';
$string['report_delete'] = 'Διαγραφή';
$string['report_deleteconfirm'] = 'Οριστική διαγραφή αυτής της προσπάθειας και όλων των απαντήσεών της; Δεν μπορεί να αναιρεθεί.';
$string['report_deleted'] = 'Η προσπάθεια διαγράφηκε.';
$string['report_exact'] = 'Ακριβώς';
$string['report_export'] = 'Εξαγωγή';
$string['report_filterany'] = 'Όλα';
$string['report_filterapply'] = 'Εφαρμογή φίλτρων';
$string['report_filterattempt'] = 'Αριθμός προσπάθειας';
$string['report_filterfrom'] = 'Έναρξη από';
$string['report_filterrangeerror'] = 'Το τέλος του διαστήματος προηγείται της αρχής του.';
$string['report_filterreset'] = 'Καθαρισμός φίλτρων';
$string['report_filterstate'] = 'Κατάσταση';
$string['report_filterto'] = 'Έναρξη έως';
$string['report_filteruser'] = 'Άτομο';
$string['report_finished'] = 'Ολοκληρωμένες';
$string['report_fraction'] = '{$a->part} / {$a->total}';
$string['report_heading'] = 'Προσπάθειες';
$string['report_hinted'] = 'Με υπόδειξη';
$string['report_hints'] = 'Επίπεδο υπόδειξης';
$string['report_kpianswered'] = 'Απαντήθηκαν';
$string['report_kpiattempts'] = 'Εμφανιζόμενες προσπάθειες';
$string['report_kpiaverage'] = 'Μέσος βαθμός (ολοκληρωμένες)';
$string['report_kpicorrect'] = 'Αποδεκτά';
$string['report_kpiexact'] = 'Απολύτως σωστά';
$string['report_kpifinished'] = 'Ολοκληρωμένες';
$string['report_kpihinted'] = 'Χρησιμοποίησαν υπόδειξη';
$string['report_kpihintedgaps'] = 'Χρειάστηκαν υπόδειξη';
$string['report_noattempts'] = 'Δεν υπάρχουν προσπάθειες ακόμη.';
$string['report_nogaps'] = 'Η έκδοση στην οποία έγινε αυτή η προσπάθεια δεν έχει κενά.';
$string['report_nomatchingattempts'] = 'Καμία προσπάθεια δεν ταιριάζει σε αυτά τα φίλτρα.';
$string['report_noresponse'] = 'Χωρίς απάντηση';
$string['report_noscope'] = 'Δεν είστε μέλος καμίας ομάδας της οποίας τις προσπάθειες μπορείτε να δείτε σε αυτή τη δραστηριότητα, επομένως δεν εμφανίζονται προσπάθειες.';
$string['report_response'] = 'Απάντηση';
$string['report_result_empty'] = 'Κενή';
$string['report_result_exact'] = 'Ακριβής';
$string['report_result_incorrect'] = 'Λανθασμένη';
$string['report_result_wordrecognized'] = 'Αναγνωρισμένη';
$string['report_score'] = 'Βαθμός';
$string['report_solution'] = 'Λύση';
$string['report_started'] = 'Έναρξη';
$string['report_state'] = 'Κατάσταση';
$string['report_state_abandoned'] = 'Εγκαταλελειμμένη';
$string['report_state_finished'] = 'Ολοκληρωμένη';
$string['report_state_inprogress'] = 'Σε εξέλιξη';
$string['report_tries'] = 'Προσπάθειες';
$string['report_user'] = 'Άτομο';
$string['report_view'] = 'Προβολή';
$string['reports'] = 'Αναφορές';
$string['resetattempts'] = 'Διαγραφή όλων των προσπαθειών και απαντήσεων των μαθητών';
$string['restore_learnerdataskipped'] = 'Εγγραφές εκπαιδευομένων που δεν επαναφέρθηκαν: {$a->count}. {$a->reason}';
$string['restore_reason_content'] = 'Το περιεχόμενο παραβιάζει τους κανόνες περιεχομένου (όρια, χρόνους, θέσεις, ποινές ή κανονικές εκφράσεις).';
$string['restore_reason_duplicatekey'] = 'Το περιεχόμενο περιέχει διπλό κλειδί τμήματος, διπλό κλειδί κενού ή διπλό επίπεδο υπόδειξης.';
$string['restore_reason_extradraft'] = 'Μια δραστηριότητα μπορεί να έχει μόνο ένα προσχέδιο.';
$string['restore_reason_foreigngap'] = 'Το κενό που απαντήθηκε δεν ανήκει στην έκδοση της προσπάθειας.';
$string['restore_reason_inconsistentattempt'] = 'Οι μετρητές της προσπάθειας δεν αντιστοιχούν στην έκδοσή της.';
$string['restore_reason_media'] = 'Το μέσο δεν πληροί τους κανόνες για τα μέσα.';
$string['restore_reason_notpublishable'] = 'Η έκδοση έχει σημειωθεί ως δημοσιευμένη αλλά δεν μπορεί να δημοσιευτεί.';
$string['restore_reason_regex'] = 'Το περιεχόμενο χρησιμοποιεί απαντήσεις με κανονικές εκφράσεις, τις οποίες δεν επιτρέπεται να χρησιμοποιείτε σε αυτή τη δραστηριότητα.';
$string['restore_reason_structure'] = 'Τα δεδομένα είναι κακοσχηματισμένα.';
$string['restore_reason_unmappeduser'] = 'Ο εκπαιδευόμενος δεν περιλαμβάνεται στην επαναφορά.';
$string['restore_reason_unmappedversion'] = 'Η έκδοση της άσκησης της προσπάθειας δεν επαναφέρθηκε.';
$string['restore_scalemissing'] = 'Η κλίμακα που χρησιμοποιείται για τη βαθμολόγηση του «{$a}» δεν περιλαμβάνεται στο αντίγραφο ασφαλείας. Η δραστηριότητα επαναφέρθηκε χωρίς βαθμολόγηση· επιλέξτε τύπο βαθμού στις ρυθμίσεις της.';
$string['restore_unpublished'] = 'Η δραστηριότητα «{$a}» επαναφέρθηκε χωρίς δημοσιευμένη έκδοση. Οι εκπαιδευόμενοι θα τη δουν μόλις δημοσιευτεί μια έκδοση.';
$string['restore_versionrejected'] = 'Η έκδοση {$a->version} δεν επαναφέρθηκε. {$a->reason}';
$string['solutionavailability'] = 'Κείμενο λύσης για τους μαθητές';
$string['solutionavailability_aftersubmission'] = 'Μετά την ολοκλήρωση της προσπάθειας';
$string['solutionavailability_always'] = 'Οποτεδήποτε';
$string['solutionavailability_help'] = 'Πότε μπορούν οι μαθητές να κατεβάσουν το πλήρες κείμενο με εμφανή τη λύση κάθε κενού.

* Ποτέ — μόνο οι διδάσκοντες μπορούν να το κατεβάσουν.
* Μετά την ολοκλήρωση της προσπάθειας — ο μαθητής μπορεί να το κατεβάσει αφού ολοκληρώσει μια προσπάθεια στην τρέχουσα έκδοση της άσκησης· δείτε επίσης «Διάθεση της λύσης μετά από».
* Οποτεδήποτε — ο μαθητής μπορεί να το κατεβάσει και πριν απαντήσει.

Οι διδάσκοντες μπορούν πάντα να το κατεβάσουν, ανεξάρτητα από αυτή τη ρύθμιση.';
$string['solutionavailability_never'] = 'Ποτέ';
$string['solutionrelease'] = 'Διάθεση της λύσης μετά από';
$string['solutionrelease_final'] = 'Την τελευταία επιτρεπόμενη προσπάθεια';
$string['solutionrelease_finished'] = 'Οποιαδήποτε ολοκληρωμένη προσπάθεια';
$string['solutionrelease_help'] = 'Ισχύει όταν οι μαθητές μπορούν να λάβουν την πλήρη απομαγνητοφώνηση μετά την προσπάθειά τους.

* Οποιαδήποτε ολοκληρωμένη προσπάθεια — μόλις ο μαθητής ολοκληρώσει μια προσπάθεια στην τρέχουσα έκδοση. Ταιριάζει στην εξάσκηση: η ανάγνωση της λύσης και η νέα προσπάθεια είναι επιδιωκόμενες.
* Την τελευταία επιτρεπόμενη προσπάθεια — μόνο όταν ο μαθητής έχει εξαντλήσει όλες τις επιτρεπόμενες προσπάθειες και δεν έχει καμία σε εξέλιξη, ώστε να μην μπορεί να ακολουθήσει άλλη. Ταιριάζει στη βαθμολόγηση· απαιτεί περιορισμένο αριθμό προσπαθειών.

Μια προσπάθεια σε προηγούμενη έκδοση της άσκησης δεν διαθέτει ποτέ τη λύση μιας νεότερης.';
$string['subplugintype_elangscript'] = 'Χειριστής γραφής';
$string['subplugintype_elangscript_plural'] = 'Χειριστές γραφής';
$string['subtitleposition'] = 'Εμφάνιση υπότιτλων';
$string['subtitleposition_below'] = 'Κάτω από το μέσο';
$string['subtitleposition_help'] = 'Πού εμφανίζονται οι διαδραστικοί υπότιτλοι.

* Κάτω από το μέσο — ολόκληρη η απομαγνητοφώνηση βρίσκεται κάτω από το μέσο σε δική της περιοχή κύλισης και ακολουθεί την αναπαραγωγή.
* Πάνω στο μέσο, κάτω ή επάνω — μόνο ο υπότιτλος που παίζει εκείνη τη στιγμή σχεδιάζεται πάνω στο μέσο.

Ένα μέσο μόνο με ήχο δεν έχει εικόνα για να σχεδιαστεί επάνω της, οπότε χρησιμοποιεί πάντα την εμφάνιση κάτω από το μέσο. Η ίδια η ρύθμιση διατηρείται και ισχύει ξανά μόλις η δραστηριότητα χρησιμοποιήσει βίντεο.';
$string['subtitleposition_overlaybottom'] = 'Πάνω στο μέσο — κάτω';
$string['subtitleposition_overlaytop'] = 'Πάνω στο μέσο — επάνω';
$string['task_migratev1_block'] = 'Μεταφορά δραστηριοτήτων της έκδοσης 1: σε αυτή την εκτέλεση {$a->block}, εκκρεμούν συνολικά {$a->pending}.';
$string['task_migratev1_blockdone'] = 'Το μπλοκ ολοκληρώθηκε: επιτυχείς: {$a->succeeded}, αποτυχημένες: {$a->failed}.';
$string['task_migratev1_failed'] = 'elang {$a->id}: ΑΠΕΤΥΧΕ — {$a->message}';
$string['task_migratev1_migrated'] = 'elang {$a->id}: μεταφέρθηκε (τμήματα: {$a->cues}, κενά: {$a->gaps}, προσπάθειες: {$a->attempts}, απαντήσεις: {$a->responses}, αρχεία μέσων: {$a->media}, αρχεία εικόνας αφίσας: {$a->posters}, σφάλματα ανάλυσης: {$a->parseerrors}, μη έγκυροι σύνδεσμοι: {$a->invalidlinks}, ορφανές απαντήσεις: {$a->orphaned})';
$string['task_migratev1_requeued'] = 'Απομένουν κι άλλες δραστηριότητες σε εκκρεμότητα· προγραμματίστηκε ένα ακόμη μπλοκ.';
$string['task_migratev1activities'] = 'Μεταφορά δραστηριοτήτων έκδοσης 1';
$string['transcriptheading'] = 'Απομαγνητοφώνηση για τους μαθητές';
$string['upgrade_v1approvaladopted'] = 'mod_elang: η αφαίρεση των παλιών δεδομένων της έκδοσης 1 που βρίσκεται σε εξέλιξη δεσμεύει πλέον και τις μεταφερμένες εκδόσεις.';
$string['upgrade_v1notremoved_blocked'] = 'mod_elang: η εγκεκριμένη αφαίρεση των παλιών δεδομένων της έκδοσης 1 δεν εκτελέστηκε: κάτι την εμποδίζει. Δείτε τη σελίδα μεταφοράς της έκδοσης 1.';
$string['upgrade_v1notremoved_busy'] = 'mod_elang: η εγκεκριμένη αφαίρεση των παλιών δεδομένων της έκδοσης 1 δεν εκτελέστηκε: εκτελούνταν άλλο βήμα της μεταφοράς της έκδοσης 1. Θα εκτελεστεί από την επόμενη αναβάθμιση.';
$string['upgrade_v1notremoved_stale'] = 'mod_elang: η εγκεκριμένη αφαίρεση των παλιών δεδομένων της έκδοσης 1 δεν εκτελέστηκε: άλλαξε από την έγκριση: {$a}. Ανακαλέστε την έγκριση και εγκρίνετε ξανά μετά από έλεγχο.';
$string['upgrade_v1removed'] = 'mod_elang: τα παλιά δεδομένα της έκδοσης 1 αφαιρέθηκαν ({$a}).';
$string['upgrade_v1signoffsreview'] = 'mod_elang: οι εγκρίσεις μεταφορών της έκδοσης 1 χωρίς σύνοψη ελέγχου χρειάζονται νέο έλεγχο: {$a->count} (αναγνωριστικά: {$a->ids})';
$string['validate_cueafterend'] = '{$a->where}: τελειώνει στα {$a->endtime} ms, μετά το μέσο ({$a->duration} ms). Η αναπαραγωγή δεν το φτάνει ποτέ.';
$string['validate_cueendbeforestart'] = '{$a}: η λήξη δεν είναι μετά την έναρξη.';
$string['validate_cuewhere'] = 'Τμήμα {$a->sortorder} ({$a->cuekey})';
$string['validate_emptysolution'] = 'Η λύση για {$a} είναι κενή.';
$string['validate_hintlevels'] = 'Τα επίπεδα υπόδειξης για {$a} δεν αποτελούν συνεχή ακολουθία που ξεκινά από το 1.';
$string['validate_negativetime'] = '{$a}: ο χρόνος έναρξης προηγείται της αρχής της ηχογράφησης.';
$string['validate_nocues'] = 'Η έκδοση δεν έχει τμήματα.';
$string['validate_nogaps'] = 'Η έκδοση δεν έχει κενά προς απάντηση.';
$string['validate_nonpositivelength'] = 'Το μήκος χαρακτήρων του {$a} πρέπει να είναι θετικό.';
$string['validate_rangeoutside'] = 'Το εύρος χαρακτήρων του {$a} βρίσκεται εκτός του κειμένου του.';
$string['validate_rangeoverlap'] = 'Το εύρος χαρακτήρων του {$a} επικαλύπτεται με άλλο κενό.';
$string['validate_unknownalgorithm'] = 'Ο αλγόριθμος βαθμολόγησης «{$a->algorithm}» για {$a->where} δεν αναγνωρίζεται.';
$string['validate_where'] = 'κενό {$a->gapkey} στο τμήμα {$a->cuekey}';
$string['verify_algorithmmismatch'] = 'Κενό {$a->gapkey}: ο αλγόριθμος βαθμολόγησης είναι «{$a->actual}», αναμενόταν «{$a->expected}».';
$string['verify_attemptcount'] = 'Ο αριθμός μεταφερμένων προσπαθειών είναι {$a->actual}, αναμένονταν {$a->expected} διακριτοί μαθητές της 1.x.';
$string['verify_jarothreshold'] = 'Το κατώφλι σύγκρισης απαντήσεων είναι {$a->actual}, αναμενόταν {$a->expected}.';
$string['verify_missingattempt'] = 'Χρήστης {$a}: αναμενόταν μεταφερμένη προσπάθεια, δεν βρέθηκε καμία.';
$string['verify_missingcue'] = 'Τμήμα {$a}: το μεταφερμένο τμήμα λείπει.';
$string['verify_missinggap'] = 'Κενό {$a}: το μεταφερμένο κενό λείπει.';
$string['verify_missinghint'] = 'Κενό {$a}: η έκδοση 1 επέτρεπε βοήθεια εδώ, αλλά δεν μεταφέρθηκε υπόδειξη.';
$string['verify_nosource'] = 'Οι γραμμές προέλευσης της έκδοσης 1 αυτής της δραστηριότητας δεν υπάρχουν πια, οπότε δεν ήταν δυνατή καμία σύγκριση.';
$string['verify_orphancue'] = 'Τμήμα {$a}: δεν βρέθηκε αντίστοιχο τμήμα της έκδοσης 1.';
$string['verify_orphangap'] = 'Κενό {$a}: δεν βρέθηκε αντίστοιχο κενό της έκδοσης 1.';
$string['verify_rangemismatch'] = 'Κενό {$a}: το εύρος χαρακτήρων δεν ταιριάζει με την πηγή της έκδοσης 1.';
$string['verify_responsecount'] = 'Χρήστης {$a->userid}: ο αριθμός μεταφερμένων απαντήσεων είναι {$a->actual}, αναμενόταν {$a->expected}.';
$string['verify_solutionmismatch'] = 'Κενό {$a->gapkey}: η λύση είναι «{$a->actual}», αναμενόταν «{$a->expected}».';
$string['verify_transcriptmismatch'] = 'Τμήμα {$a}: η απομαγνητοφώνηση δεν ταιριάζει με την πηγή της έκδοσης 1.';
$string['verify_unexpectedhint'] = 'Κενό {$a}: η έκδοση 1 δεν επέτρεπε βοήθεια εδώ, αλλά μεταφέρθηκε υπόδειξη.';
