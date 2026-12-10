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
 * Arabic strings for mod_elang.
 *
 * Not shipped: .gitattributes keeps every language pack except English out of
 * the release archive. This file exists to be uploaded to AMOS, where the
 * translator community owns it from then on.
 *
 * Terminology follows the existing AMOS translation of mod_elang 1.3.5 so that
 * learners who know the old version meet the same words: الترجمات for
 * subtitles, الفراغات for gaps, الفيديو for video, العنوان for title. The
 * string ids themselves are new — 2.0 rebuilt the interface — so nothing could
 * be carried over automatically.
 *
 * Strings not yet translated fall back to English, which is Moodle's normal
 * behaviour and makes a partial pack usable rather than broken.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedlanguages'] = 'لغات المحتوى المسموح بها';
$string['allowedlanguages_desc'] = 'لغات المحتوى المعروضة عند إنشاء إملاء بالفيديو أو تحريره. لا تختر أياً منها لعرض قائمة اللغات كاملة. يحتفظ النشاط باللغة المخزَّنة فيه حتى لو أزلتها من هنا لاحقاً.';
$string['allowtranscriptdownload'] = 'تنزيل النص للمتعلمين';
$string['allowtranscriptdownload_help'] = 'عند تفعيله، يمكن للمتعلمين تنزيل ورقة عمل النص، مع إخفاء كل فراغ، بصيغة ‏PDF أو ‏Word أو ‏OpenDocument أو نص.

هذا الخيار معطّل افتراضياً. ويمكن للمعلمين تنزيل النص دائماً بصرف النظر عن هذا الإعداد.';
$string['allowtranscriptdownload_label'] = 'يمكن للمتعلمين تنزيل ورقة العمل';
$string['attemptlimit'] = 'المحاولات المسموح بها';
$string['attemptlimit_help'] = 'عدد المحاولات التي يمكن لكل متعلم بدؤها. كل محاولة بدأت تُحتسب، حتى المتروكة. الدرجة هي أفضل محاولة منتهية.

غير محدود يناسب التدريب. في نشاط مُقيَّم حدّد عدد المحاولات وفكّر في إتاحة الحل بعد آخر محاولة فقط.';
$string['attemptlimit_unlimited'] = 'غير محدود';
$string['cli_decommission_aborted'] = 'أُلغي، لم يُسجَّل شيء.';
$string['cli_decommission_blocked'] = 'إزالة البيانات القديمة من الإصدار 1 محظورة:';
$string['cli_decommission_checkonly'] = 'فحص فقط، لم يُسجَّل شيء.';
$string['cli_decommission_confirm'] = 'اعتماد الإزالة؟ ستزيل الترقية التالية لهذه الإضافة البيانات القديمة من الإصدار 1 نهائيًا. اكتب "yes" للمتابعة:';
$string['cli_decommission_help'] = 'إزالة البيانات القديمة من الإصدار 1 لـ mod_elang.

يسجّل هذا السكربت القرار فقط. تُزال الجداول elang_cues و elang_users
و elang_help و elang_check والعمود elang.options في الترقية التالية
لهذه الإضافة، وفقط إن لم يحظرها شيء حينها.

Options:
  --check    عرض ما تبقى وما يحظر الإزالة؛ دون تسجيل أي شيء.
  --approve  تسجيل الاعتماد إن لم يحظره شيء.
  --yes      عدم السؤال (مع --approve).
  --revoke   سحب اعتماد مسجَّل.
  -h, --help هذه المساعدة.';
$string['cli_decommission_left'] = 'البنى القديمة من الإصدار 1 على هذا الموقع: {$a}';
$string['cli_decommission_noadmin'] = 'لم يُعثر على حساب مسؤول للموقع. تُسجَّل الموافقة باسم مسؤول، لذا لم يُسجَّل شيء.';
$string['cli_decommission_noapproval'] = 'لم يكن هناك اعتماد مسجَّل.';
$string['cli_decommission_orphans'] = 'صفوف قديمة لأنشطة لم تعد موجودة (تُزال مع جداولها): {$a}';
$string['cli_migrate_aborted'] = 'أُلغي، لم يُجدوَل شيء.';
$string['cli_migrate_badblocksize'] = 'يجب أن يكون --blocksize عددًا صحيحًا موجبًا.';
$string['cli_migrate_confirm'] = 'سيؤدي هذا إلى جدولة مهمة خلفية تكتب بيانات جديدة للإصدار 2 للأنشطة المذكورة أعلاه (الأنشطة في كل تشغيل للمهمة: {$a}). تبقى جداول الإصدار 1 وعمود elang.options دون تغيير. اكتب "yes" للمتابعة:';
$string['cli_migrate_dryrun'] = 'تشغيل تجريبي فقط، لم يُكتب شيء. أعد التشغيل مع --execute لإجراء الهجرة.';
$string['cli_migrate_entry'] = 'النشاط {$a->id} "{$a->name}": المقاطع: {$a->cues}، الفراغات: {$a->gaps}، المتعلمون: {$a->learners}، خوارزمية التقييم: {$a->algorithm}';
$string['cli_migrate_help'] = 'هجرة أنشطة الإصدار 1 من mod_elang إلى الإصدار 2.

Options:
  --dry-run        عرض ما ستتم هجرته؛ دون كتابة أي شيء.
  --execute        جدولة مهمة الهجرة الخلفية.
  --blocksize=<n>  الأنشطة في كل تشغيل للمهمة (الافتراضي: {$a}؛ مع --execute فقط).
  --yes            عدم السؤال (مع --execute فقط).
  -h, --help       هذه المساعدة.

يلزم تحديد أحد الخيارين --dry-run أو --execute بالضبط.';
$string['cli_migrate_pending'] = 'أنشطة الإصدار 1 التي تنتظر الهجرة: {$a}';
$string['cli_migrate_queued'] = 'تمت جدولة مهمة الهجرة. ستُنفَّذ في دورة cron التالية (php admin/cli/cron.php)، أو فوراً عبر: php admin/cli/adhoc_task.php --execute';
$string['completiondetail_completionfinishattempt'] = 'إنهاء محاولة';
$string['completionfinishattempt'] = 'على الطالب إنهاء محاولة';
$string['cuepausemode'] = 'التوقف عند حدود الترجمة المصاحبة';
$string['cuepausemode_auto'] = 'تلقائي';
$string['cuepausemode_help'] = 'ما إذا كان الوسيط يتوقف عند نهاية الترجمة المصاحبة.

* تلقائي — يستمر التشغيل، ولا يتوقف عند نهاية ترجمة مصاحبة إلا ما دام العمل جارياً عليها، أي بعد النقر عليها أو على أحد فراغاتها، أو بعد نقل تركيز لوحة المفاتيح إلى أحدها.
* التوقف عند كل ترجمة مصاحبة غير مُجابة — يتوقف التشغيل عند نهاية كل ترجمة مصاحبة ما يزال فيها فراغ فارغ، وينتظر الاستئناف.
* عدم التوقف أبداً — يستمر التشغيل حتى نهاية الوسيط.

لا يتوقف أي من الخيارين الأولين عند ترجمة مصاحبة امتلأت كل فراغاتها: فذلك عمل منجَز، والتوقف هناك يطلب ضغطة مفتاح بلا فائدة. وهذا يعني أيضاً أن المرور الثاني على التمرين لا يتوقف إلا حيث ما يزال هناك نقص.';
$string['cuepausemode_nostop'] = 'عدم التوقف أبداً';
$string['cuepausemode_stop'] = 'التوقف عند كل ترجمة مصاحبة غير مُجابة';
$string['decommission_blocker_pending'] = 'أنشطة من الإصدار 1 لم تُهاجَر بعد: {$a->count} (المعرّفات: {$a->examples})';
$string['decommission_blocker_queued'] = 'مهمة هجرة للإصدار 1 في قائمة الانتظار أو قيد التشغيل.';
$string['decommission_blocker_stalesignoff'] = 'أنشطة معتمدة تغيّر مصدرها من الإصدار 1 أو نسختها المُهاجَرة بعد الاعتماد: {$a->count} (المعرّفات: {$a->examples})';
$string['decommission_blocker_unapproved'] = 'أنشطة مُهاجَرة لم تُعتمد بعد: {$a->count} (المعرّفات: {$a->examples})';
$string['decommission_blocker_unclassified'] = 'أنشطة لها صفوف قديمة من الإصدار 1 دون أصل مسجَّل: {$a->count} (المعرّفات: {$a->examples})';
$string['decommission_blocker_unreviewedsignoff'] = 'أنشطة معتمدة بلا خلاصة مراجعة محفوظة (لم يُقارَن الاعتماد بأي مراجعة قط): {$a->count} (المعرّفات: {$a->examples})';
$string['editor_addcue'] = 'إضافة مقطع';
$string['editor_addgap'] = 'تعليم فراغ من التحديد';
$string['editor_addhint'] = 'إضافة تلميح';
$string['editor_addvariant'] = 'إضافة صيغة';
$string['editor_advanced'] = 'إعدادات متقدمة';
$string['editor_algoexact'] = 'تطابق تام';
$string['editor_algorithm'] = 'المطابقة';
$string['editor_algowordrecognized'] = 'قبول الإجابات المقاربة';
$string['editor_answers'] = 'الصيغ المقبولة';
$string['editor_autosaved'] = 'حُفظت كل التغييرات.';
$string['editor_autosaveerror'] = 'تعذر الحفظ التلقائي — استخدم «حفظ» لإعادة المحاولة.';
$string['editor_captureend'] = 'تعيين النهاية من التشغيل';
$string['editor_capturestart'] = 'تعيين البداية من التشغيل';
$string['editor_createdraft'] = 'إنشاء مسودة جديدة';
$string['editor_cueactions'] = 'إجراءات المقطع';
$string['editor_cuecount'] = 'المقاطع: {$a}';
$string['editor_cuenotsaved'] = 'لم يُحفظ';
$string['editor_currentmedia'] = 'الوسيط الحالي:';
$string['editor_deletecue'] = 'حذف المقطع';
$string['editor_deletegap'] = 'حذف الفراغ';
$string['editor_emptytranscript'] = '(لا يوجد نص بعد)';
$string['editor_endtime'] = 'وقت النهاية';
$string['editor_formatsubrip'] = '‏SubRip ‏(.srt)';
$string['editor_formatwebvtt'] = '‏WebVTT ‏(.vtt)';
$string['editor_gapcount'] = 'الفراغات: {$a}';
$string['editor_gaphasalternatives'] = 'له صيغ مقبولة';
$string['editor_gaphashints'] = 'له تلميحات';
$string['editor_gapmode_exact'] = 'تطابق تام';
$string['editor_gapmode_wordrecognized'] = 'تُقبل الإجابات القريبة';
$string['editor_gaprange'] = 'موضع الفراغ (بالأحرف)';
$string['editor_gaprangevalue'] = 'موضع الفراغ (بالأحرف): {$a->start}–{$a->end}';
$string['editor_gapunplaceable_outofrange'] = 'هذه الفجوة خارج النص ولا يمكن عرضها في موضعها.';
$string['editor_gapunplaceable_overlap'] = 'هذه الفجوة تتداخل مع أخرى ولا يمكن عرضها في موضعها.';
$string['editor_gotomedia'] = 'الانتقال إلى الوسائط';
$string['editor_heading'] = 'محرر محتوى التمرين';
$string['editor_hints'] = 'التلميحات';
$string['editor_hinttext'] = 'نص التلميح';
$string['editor_hinttype'] = 'النوع';
$string['editor_hinttype_firstletter'] = 'الحرف الأول';
$string['editor_hinttype_partial'] = 'جزئي';
$string['editor_hinttype_solution'] = 'الحل';
$string['editor_hinttype_text'] = 'نص حر';
$string['editor_hinttype_translation'] = 'ترجمة';
$string['editor_hinttype_wordlength'] = 'طول الكلمة';
$string['editor_import'] = 'استيراد الترجمات المصاحبة';
$string['editor_importappend'] = 'إضافة إلى المقاطع الموجودة';
$string['editor_importapply'] = 'استيراد';
$string['editor_importcancel'] = 'إلغاء';
$string['editor_importcheck'] = 'فحص المحتوى';
$string['editor_importchecking'] = 'جارٍ الفحص…';
$string['editor_importcuecount'] = 'المقاطع الموجودة';
$string['editor_importduration'] = 'المدة';
$string['editor_importedcues'] = 'المقاطع المستوردة: {$a}';
$string['editor_importfilehint'] = 'اختر ملف ‏WebVTT ‏(.vtt) أو ‏SubRip ‏(.srt) يحتوي على ترجمات مصاحبة.';
$string['editor_importformat'] = 'التنسيق';
$string['editor_importfromfile'] = 'رفع ملف';
$string['editor_importfromtext'] = 'لصق نص';
$string['editor_importgapcount'] = 'الفراغات الموجودة';
$string['editor_importhint'] = 'الصق محتوى ‏WebVTT أو ‏SubRip، ثم استورده كمقاطع.';
$string['editor_importparseerror'] = 'تعذرت قراءة هذا المحتوى بتنسيق ‏WebVTT أو ‏SubRip.';
$string['editor_importpastedtext'] = 'نص ملصق';
$string['editor_importreaderror'] = 'تعذرت قراءة الملف.';
$string['editor_importready'] = 'جاهز للاستيراد';
$string['editor_importreplace'] = 'استبدال كل المقاطع';
$string['editor_importreplacedcues'] = 'استُبدلت المقاطع؛ المستورد حديثاً: {$a}';
$string['editor_importsource'] = 'المصدر';
$string['editor_importsummary'] = 'ما تم العثور عليه';
$string['editor_importtoolarge'] = 'حجم هذا الملف {$a->size}؛ الاستيراد يقبل {$a->max} كحد أقصى.';
$string['editor_importwrongtype'] = 'اختر ملف ترجمة مصاحبة ({$a}).';
$string['editor_insertafter'] = 'إدراج مقطع بعده';
$string['editor_insertbefore'] = 'إدراج مقطع قبله';
$string['editor_invalidtime'] = 'أدخل وقتاً بالصيغة mm:ss.SSS، مثلاً 01:05.400.';
$string['editor_linkurl'] = 'رابط مرجعي';
$string['editor_linkurl_help'] = 'يظهر بجانب الفراغ كموضع للبحث عن الكلمة. اتركه فارغاً إن لم تُرد رابطاً.';
$string['editor_loaderror'] = 'تعذر تحميل المحرر. يرجى إعادة تحميل الصفحة.';
$string['editor_loaderrorreason'] = 'تعذر تحميل المحرر: {$a}';
$string['editor_loading'] = 'جارٍ تحميل المحرر…';
$string['editor_maxlength'] = 'الطول الأقصى';
$string['editor_maxlength_help'] = 'يحدّ عدد الأحرف التي يمكن للمتعلم إدخالها. القيمة 0 تعني بلا حد.';
$string['editor_media'] = 'الوسائط';
$string['editor_mediafile'] = 'ملف مرفوع';
$string['editor_mediakind'] = 'نوع الوسيط';
$string['editor_medianone'] = 'لا شيء';
$string['editor_mediaprovider'] = 'المزود';
$string['editor_mediaproviderref'] = 'مرجع المزود';
$string['editor_mediaproviderrefhint'] = 'معرّف الفيديو أو رابطه بأي صيغة شائعة (مثل ‎youtu.be/…).';
$string['editor_mediasaved'] = 'حُفظ الوسيط.';
$string['editor_mediaurl'] = 'رابط مباشر';
$string['editor_nocues'] = 'لا توجد مقاطع بعد. أضف مقطعاً أو استورد ترجمات مصاحبة.';
$string['editor_nocueselected'] = 'اختر مقطعاً من القائمة لتحريره.';
$string['editor_nocuesmatch'] = 'لا يطابق أي مقطع هذا البحث.';
$string['editor_nodraftnotice'] = 'لا توجد مسودة لتحريرها. تبدأ المسودة الجديدة نسخةً من النسخة المنشورة، ويظل المتعلمون يرون النسخة المنشورة حتى تُنشر المسودة.';
$string['editor_nogaps'] = 'لا توجد فراغات';
$string['editor_nomedia'] = 'لا شيء';
$string['editor_nomedianotice'] = 'أضف ملف الفيديو أو الصوت في تبويب الوسائط أولاً. تُوقَّت الترجمات المصاحبة على الوسيط، لذا يحتاجه المحرر قبل أن تتمكن من العمل على المقاطع والفراغات.';
$string['editor_novideotrack'] = 'لا يستطيع هذا المتصفح فك ترميز مسار الفيديو لهذا الوسيط (يُشغَّل الصوت فقط)، وسيرى المتعلمون صورة سوداء. يرجى إعادة ترميز الملف بصيغة ‏H.264/MP4 (مثلاً باستعمال ‏ffmpeg أو ‏HandBrake) ورفعه من جديد.';
$string['editor_onboardinggaps'] = 'حدد كلمة في مقطع وعلّمها كفراغ.';
$string['editor_onboardingimport'] = 'استورد ترجمات مصاحبة ‏WebVTT أو ‏SubRip، أو أضف المقاطع يدوياً.';
$string['editor_onboardingintro'] = 'أنشئ تمريناً في ثلاث خطوات:';
$string['editor_onboardingmedia'] = 'اختر وسيطاً (رفع، أو رابط، أو مزود).';
$string['editor_onboardingtitle'] = 'ابدأ تمرينك';
$string['editor_onlywarnings'] = 'المقاطع ذات التحذيرات فقط';
$string['editor_parsegaps'] = 'التعرف على علامات الفراغات: ‏[كلمة] ينشئ فراغاً مع السماح بالتلميحات، و‏{كلمة} ينشئ فراغاً بدونها.';
$string['editor_penalty'] = 'الخصم';
$string['editor_poster'] = 'صورة الغلاف';
$string['editor_preview'] = 'معاينة المتعلم';
$string['editor_problem_afterduration'] = 'وقت النهاية يقع بعد نهاية الوسيط.';
$string['editor_problem_endbeforestart'] = 'وقت النهاية يساوي وقت البداية أو يسبقه.';
$string['editor_problem_negativestart'] = 'وقت البداية يسبق بداية التسجيل.';
$string['editor_publish'] = 'نشر';
$string['editor_publishblocked'] = 'تعذّر حتى الآن حفظ بعض الترجمات المصاحبة. صحّحها قبل النشر.';
$string['editor_published'] = 'نُشرت النسخة.';
$string['editor_removehint'] = 'إزالة التلميح';
$string['editor_removevariant'] = 'إزالة';
$string['editor_repaircue'] = 'تصحيح وقت النهاية';
$string['editor_ruleapplied'] = 'أُنشئت %count% فراغات من القاعدة.';
$string['editor_ruleapply'] = 'تطبيق %count% فراغات';
$string['editor_ruleerror'] = 'تعذر إنشاء الفراغات.';
$string['editor_ruleeverynth'] = 'كل كلمة رقم ن';
$string['editor_rulefound'] = 'وجدت القاعدة %count% فراغات.';
$string['editor_rulegenerate'] = 'إنشاء الفراغات';
$string['editor_ruleinterval'] = 'الفاصل (ن)';
$string['editor_ruletype'] = 'قاعدة الفراغات';
$string['editor_rulewordlist'] = 'الكلمات المراد إخفاؤها';
$string['editor_rulewords'] = 'قائمة كلمات';
$string['editor_save'] = 'حفظ المسودة';
$string['editor_saved'] = 'حُفظت المسودة.';
$string['editor_savedwithproblems'] = 'حُفظ ما أمكن حفظه؛ بعض الترجمات المصاحبة تحتاج انتباهًا.';
$string['editor_saveerror'] = 'تعذر حفظ المسودة.';
$string['editor_savemedia'] = 'حفظ الوسيط';
$string['editor_saving'] = 'جارٍ الحفظ…';
$string['editor_searchcues'] = 'البحث في المقاطع';
$string['editor_selecttext'] = 'حدد أولاً الكلمة المراد إخفاؤها في النص.';
$string['editor_sizebytes'] = '{$a} بايت';
$string['editor_sizekb'] = '{$a} كيلوبايت';
$string['editor_sizemb'] = '{$a} ميغابايت';
$string['editor_solution'] = 'الحل';
$string['editor_starttime'] = 'وقت البداية';
$string['editor_timerange'] = '{$a->start} – {$a->end}';
$string['editor_transcript'] = 'النص';
$string['editor_unsaved'] = 'تغييرات غير محفوظة';
$string['editor_uploadmedia'] = 'رفع ملفات الوسائط';
$string['editor_variantisregex'] = 'معاملة {$a} كتعبير نمطي';
$string['editor_variantmatching'] = 'كيفية مطابقة الصيغ المقبولة';
$string['editor_warnemptysolution'] = 'فراغ بلا حل';
$string['editor_warnnotranscript'] = 'لا يوجد نص';
$string['editor_warntiming'] = 'النهاية ليست بعد البداية';
$string['editor_waveform'] = 'الشكل الموجي للصوت';
$string['elang:addinstance'] = 'إضافة إملاء بالفيديو جديد';
$string['elang:attempt'] = 'أداء إملاء بالفيديو';
$string['elang:deleteattempts'] = 'حذف محاولات المتعلمين';
$string['elang:exportreports'] = 'تصدير تقارير تحتوي على بيانات شخصية';
$string['elang:exportsolution'] = 'تصدير نص الحل الكامل';
$string['elang:exporttranscript'] = 'تصدير ورقة عمل النص كمستند';
$string['elang:manage'] = 'إنشاء محتوى التمارين وتحريره';
$string['elang:useregex'] = 'استعمال التعابير النمطية في الإجابات المقبولة';
$string['elang:view'] = 'عرض إملاء بالفيديو';
$string['elang:viewreports'] = 'عرض تقارير المتعلمين';
$string['error_attemptlimitreached'] = 'لقد استنفدت كل المحاولات المسموح بها لهذا النشاط (الحد الأقصى: {$a}).';
$string['error_attemptnotinprogress'] = 'لم تعد هذه المحاولة جارية.';
$string['error_contentlimit'] = 'يتجاوز المحتوى حداً ({$a->what}: {$a->limit} كحد أقصى).';
$string['error_couldnotobtainlock'] = 'تعذر الحصول على قفل لهذه العملية. يرجى المحاولة مرة أخرى.';
$string['error_draftchanged'] = 'نُشرت المسودة التي عرضتها هذه الصفحة أو أُهملت أو استُبدلت في هذه الأثناء. لم يُحفظ شيء؛ تعرض الصفحة الآن الحالة الحالية.';
$string['error_draftrevisionmismatch'] = 'تغيّرت هذه المسودة منذ أن حمّلتها. يرجى إعادة التحميل والمحاولة مرة أخرى.';
$string['error_duplicatecuekey'] = 'يتشارك مقطعان المفتاح ‏\'{$a}\'؛ يحتاج كل مقطع إلى مفتاح فريد.';
$string['error_duplicategapkey'] = 'يتشارك فراغان في المقطع نفسه المفتاح ‏\'{$a}\'؛ يحتاج كل فراغ إلى مفتاح فريد.';
$string['error_duplicatehintlevel'] = 'لأحد الفراغات تلميحان بالمستوى {$a}؛ يجب أن يكون كل مستوى تلميح فريداً.';
$string['error_foreigndraftarea'] = 'منطقة الرفع لا تخصك. ارفع الملف مرة أخرى.';
$string['error_gapnotinattemptversion'] = 'لا ينتمي هذا الفراغ إلى نسخة التمرين الخاصة بهذه المحاولة.';
$string['error_importnocues'] = 'تعذرت قراءة أي ترجمة مصاحبة من هذا المحتوى. يحتوي ملف ‏WebVTT أو ‏SubRip على سطر توقيت مثل 00:00:01.000 --> 00:00:04.000 فوق كل ترجمة مصاحبة.';
$string['error_importnotutf8'] = 'هذا الملف ليس ‏UTF-8 صالحاً. غالباً حُفظ بترميز أقدم — افتحه في محرر نصوص واحفظه من جديد بترميز ‏UTF-8.';
$string['error_importtoolarge'] = 'حجم هذا الملف {$a->size}؛ الاستيراد يقبل {$a->max} كحد أقصى. ملف الترجمة المصاحبة لتسجيل درس أصغر من ذلك بكثير، لذا من غير المرجح أن يكون هذا ملف ترجمة مصاحبة.';
$string['error_importtoomanycues'] = 'الترجمات المصاحبة في هذا الملف: {$a->count}؛ يقبل الاستيراد {$a->max} كحد أقصى.';
$string['error_invalidattemptlimit'] = 'اختر أحد أعداد المحاولات المعروضة.';
$string['error_invalidcuepausemode'] = 'اختر أحد الخيارات المعروضة للتوقف عند حدود الترجمة المصاحبة.';
$string['error_invalidcuetime'] = 'يجب أن تكون أوقات المقاطع أجزاء ألف من الثانية صحيحة بين 0 و24 ساعة.';
$string['error_invalidgradingalgorithm'] = 'خوارزمية التقييم ‏\'{$a}\' ليست ‏exact ولا ‏wordrecognized.';
$string['error_invalidhintlevel'] = 'يجب أن تكون مستويات التلميح أعداداً صحيحة من 1 إلى {$a}.';
$string['error_invalidhinttype'] = 'نوع التلميح ‏\'{$a}\' ليس من الأنواع المسموح بها.';
$string['error_invalidisregex'] = 'يجب أن تكون علامة التعبير النمطي لصيغة الإجابة 0 أو 1.';
$string['error_invalidlinkurl'] = 'يجب أن يكون رابط الفراغ عنواناً كاملاً يبدأ بـ ‏http:// أو ‏https://.';
$string['error_invalidmaxlength'] = 'يجب أن يكون الحد الأقصى لطول إجابة الفراغ، بالأحرف، بين 0 و{$a}.';
$string['error_invalidmediaduration'] = 'يجب أن تكون مدة الوسائط بين 0 و86400 ثانية.';
$string['error_invalidmediafile'] = 'الملف المرفوع ليس ملف صوت أو فيديو يستطيع هذا النشاط تشغيله.';
$string['error_invalidmediakind'] = 'نوع الوسيط المختار ليس ملفاً ولا رابطاً ولا مزوداً.';
$string['error_invalidmediamime'] = 'يجب أن يكون نوع الوسائط نوع صوت أو فيديو مثل ‏video/mp4.';
$string['error_invalidpenalty'] = 'يجب أن يكون خصم التلميح بين 0 و1.';
$string['error_invalidposterfile'] = 'يجب أن تكون الصورة الملصقة بصيغة ‏JPEG أو ‏PNG أو ‏GIF أو ‏WebP.';
$string['error_invalidproviderref'] = '‏\'{$a}\' ليس معرّف فيديو ولا رابطاً معروفاً لهذا المزود.';
$string['error_invalidregexpattern'] = '‏\'{$a}\' ليس تعبيراً نمطياً صالحاً.';
$string['error_invalidsolutionavailability'] = 'اختر أحد الخيارات المعروضة لتحديد متى يمكن للمتعلمين رؤية نص الحل.';
$string['error_invalidsolutionrelease'] = 'اختر أحد خيارات الإتاحة المعروضة.';
$string['error_invalidsourceurl'] = 'أدخل عنواناً كاملاً يبدأ بـ ‏http:// أو ‏https://، أو رابط ‏YouTube أو ‏Vimeo.';
$string['error_invalidsubtitleposition'] = 'اختر أحد الخيارات المعروضة لموضع عرض الترجمات المصاحبة.';
$string['error_invalidtext'] = 'يحتوي المحتوى على مفتاح فارغ أو نص ليس بترميز ‏UTF-8 صالح.';
$string['error_invalidv1cuejson'] = 'تعذر تحليل مقطع الإصدار 1 هذا.';
$string['error_mediacombination'] = 'تخلط الوسائط المحفوظة إعدادات أنواع وسائط مختلفة.';
$string['error_mediafiletoolarge'] = 'الملف أكبر من الحجم المسموح به {$a}.';
$string['error_mediaformstale'] = 'لم يُحفظ الوسيط: تغيّرت المسودة في مكان آخر (تبويب آخر أو المحرر أو نشر) منذ تحميل هذه الصفحة. تعرض الصفحة الآن الحالة الحالية؛ تحقّق منها واحفظ مرة أخرى.';
$string['error_negativegapoffset'] = 'يجب ألا يكون موضع الفراغ أو طوله سالباً.';
$string['error_noaccesstoattempt'] = 'ليس لديك صلاحية الوصول إلى هذه المحاولة.';
$string['error_nomorehints'] = 'لا تتوفر تلميحات إضافية لهذا الفراغ.';
$string['error_nopublishedversion'] = 'لا يحتوي هذا التمرين على محتوى منشور بعد.';
$string['error_postrequired'] = 'لا يمكن تنفيذ هذا الإجراء إلا بزره في الصفحة.';
$string['error_regextoocostly'] = 'قد يستغرق فحص التعبير النمطي ‏\'{$a}\' وقتاً طويلاً جداً. بسّطه، مثلاً بتجنب التكرار المتداخل مثل ‏(a+)+.';
$string['error_responsetoolong'] = 'إجابتك طويلة جداً. الحد الأقصى لعدد الأحرف لهذا الفراغ: {$a}.';
$string['error_solutionnotavailable'] = 'نص الحل غير متاح لك في هذا النشاط.';
$string['error_solutionreleasenolimit'] = 'لا يمكن أن ينتظر الحل آخر محاولة إلا إذا كان عدد المحاولات محدودًا.';
$string['error_staleattemptstate'] = 'عرضك لهذه المحاولة غير محدّث. يرجى إعادة تحميل الحالة الحالية والمحاولة مرة أخرى.';
$string['error_toomanymediafiles'] = 'لا يمكن أن تحتوي النسخة إلا على ملف وسائط واحد وصورة ملصقة واحدة.';
$string['error_transcriptnotavailable'] = 'لا يوجد نص متاح لك للتنزيل في هذا النشاط.';
$string['error_unknowngaprule'] = 'نوع قاعدة الفراغات ‏\'{$a}\' غير معروف.';
$string['error_unknownmediaprovider'] = '‏\'{$a}\' ليس من مزودي الوسائط المدعومين.';
$string['error_v1alreadyapproved'] = 'هجرة النشاط {$a} معتمَدة بالفعل.';
$string['error_v1decommissionblocked'] = 'إزالة البيانات القديمة من الإصدار 1 محظورة: {$a}';
$string['error_v1digestencoding'] = 'لا يمكن حساب تجزئة قانونية لبيانات الإصدار 1 في {$a} (مثلًا بسبب ترميز UTF-8 غير صالح). لا يمكن التحقق من أي شيء يعتمد عليها أو اعتماده أو إزالته حتى تُصحَّح البيانات.';
$string['error_v1findingsnotaccepted'] = 'وجد التحقق اختلافات ({$a}). لا تعتمد إلا بعد قبولها صراحةً كاستثناء.';
$string['error_v1lifecyclebusy'] = 'خطوة أخرى من هجرة الإصدار 1 قيد التشغيل حاليًا. حاول مرة أخرى بعد قليل.';
$string['error_v1nolegacydata'] = 'لم تعد هناك بيانات قديمة من الإصدار 1 على هذا الموقع.';
$string['error_v1notmigrated'] = 'النشاط {$a} ليس نشاطًا مُهاجَرًا من الإصدار 1.';
$string['error_v1removalinprogress'] = 'بدأت إزالة البيانات القديمة من الإصدار 1 ولم تكتمل بعد. لن تصبح عمليات الاعتماد والسحب والهجرة والتحقق ممكنة مجددًا إلا بعد أن تُكمل الترقية الإزالة.';
$string['error_v1removalinterrupted_busy'] = 'mod_elang: بدأت إزالة البيانات القديمة من الإصدار 1 لكن لا يمكن متابعتها: تجري حاليًا خطوة أخرى من هجرة الإصدار 1. يبقى إصدار المكوّن الإضافي دون تغيير؛ شغّل الترقية مرة أخرى.';
$string['error_v1removalinterrupted_stale'] = 'mod_elang: بدأت إزالة البيانات القديمة من الإصدار 1 لكنها توقفت قبل خطوتها التالية، لأن شيئًا ما يختلف عن الاعتماد: {$a}. لم يُزَل أي شيء آخر ويبقى إصدار المكوّن الإضافي دون تغيير. استعد الحالة المعتمدة (أو النسخة الاحتياطية لقاعدة البيانات) وشغّل الترقية مرة أخرى.';
$string['error_v1removalstarted'] = 'بدأت إزالة البيانات القديمة من الإصدار 1؛ لا يمكن جدولة أي هجرة أخرى.';
$string['error_v1stalereview'] = 'تغيّرت هجرة النشاط {$a} منذ التحقق منها، أو لم يُتحقق منها قط. تحقق منها مجددًا وراجع النتيجة الجديدة قبل الاعتماد.';
$string['error_versionnotadraft'] = 'يمكن تحرير النسخ المسودة فقط.';
$string['error_versionnotfound'] = 'لم تعد نسخة التمرين هذه موجودة.';
$string['error_versionnotpublishable'] = 'تعذر نشر هذه النسخة: {$a}';
$string['event_v1decommissionapproved'] = 'اعتماد إزالة البيانات القديمة من الإصدار 1';
$string['event_v1migrationapproved'] = 'اعتماد هجرة الإصدار 1';
$string['export_audienceafterlastattempt'] = 'يمكن للمتعلمين تنزيله بعد استنفاد كل محاولاتهم';
$string['export_audienceaftersubmission'] = 'يمكن للمتعلمين تنزيله بعد إنهاء محاولة على الإصدار الحالي';
$string['export_audiencealways'] = 'يمكن للمتعلمين تنزيل هذا في أي وقت';
$string['export_audiencestaff'] = 'لهيئة التدريس المخوَّلة فقط — غير متاح للمتعلمين';
$string['export_docx'] = 'تنزيل بصيغة ‏Word ‏(DOCX)';
$string['export_downloadpdf'] = 'تنزيل ‏PDF';
$string['export_heading'] = 'تصدير النص';
$string['export_intro'] = 'نزّل نص هذا التمرين بعدة صيغ.';
$string['export_moreformats'] = 'صيغ أخرى';
$string['export_nocontent'] = 'لا يوجد نص منشور للتصدير بعد.';
$string['export_odt'] = 'تنزيل بصيغة ‏OpenDocument ‏(ODT)';
$string['export_solution'] = 'نص الحل';
$string['export_solutionhint'] = 'النص الكامل مع إظهار حل كل فراغ.';
$string['export_text'] = 'تنزيل كنص';
$string['export_versionnote'] = 'تستند عمليات التصدير إلى النسخة المنشورة حالياً من هذا التمرين.';
$string['export_worksheet'] = 'ورقة عمل (الفراغات مخفية)';
$string['export_worksheethint'] = 'النص مع إخفاء كل فراغ. جاهز للتوزيع كمادة للمتعلمين.';
$string['filearea_media'] = 'الوسائط';
$string['filearea_poster'] = 'صورة الغلاف';
$string['gradingheading'] = 'تقييم الإجابات';
$string['gradingriskwarning'] = 'إذا حصل المتعلمون على الحل بينما لا تزال محاولات أخرى ممكنة، فيمكنهم رفع درجتهم والحل بين أيديهم، لأن الدرجة هي أفضل محاولة منتهية. في نشاط مُقيَّم حدّد المحاولات وأتِح الحل بعد آخر محاولة مسموح بها فقط؛ أما في التدريب فهذا مقصود.';
$string['import_badtiming'] = 'تعذرت قراءة سطر التوقيت: {$a}';
$string['import_emptytranscript'] = 'تم تخطي مقطع بلا نص.';
$string['import_warnlinetoolong'] = 'تم تخطي الكتلة {$a->block}: أحد أسطرها أطول مما يمكن أن يكون عليه سطر الترجمة المصاحبة (الحد الأقصى لعدد الأحرف: {$a->max}).';
$string['jarothreshold'] = 'عتبة التشابه';
$string['jarothreshold_help'] = 'بالنسبة للفراغات المضبوطة على «قبول الإجابات المقاربة»، هذه هي أدنى درجة تشابه Jaro بين الإجابة المتوقعة والإجابة المكتوبة. القيمة 1 تتطلب تطابقاً تاماً بعد التطبيع الخاص باللغة؛ والقيم الأدنى تقبل كتابات مختلفة أكثر فأكثر.';
$string['jarothresholdrange'] = 'يجب أن تكون العتبة بين 0 و1.';
$string['language'] = 'لغة المحتوى';
$string['language_help'] = 'اختر لغة محتوى التمرين. تتحكم في كيفية مقارنة الإجابات، بما في ذلك حالة الأحرف والنقحرة. اختر «عام (غير محدد)» إذا لم ترغب في معالجة خاصة بلغة معينة. تبدأ نسخ المحتوى الجديدة من هذا الإعداد.';
$string['language_none'] = 'عام (غير محدد)';
$string['limitname_answers'] = 'الإجابات المقبولة لكل فراغ';
$string['limitname_characters'] = 'الأحرف';
$string['limitname_contentchars'] = 'حرفًا من النص في الإصدار كله';
$string['limitname_cues'] = 'الترجمات المصاحبة';
$string['limitname_gaps'] = 'الفراغات';
$string['limitname_gapspercue'] = 'الفراغات لكل ترجمة مصاحبة';
$string['limitname_hints'] = 'التلميحات لكل فراغ';
$string['limitname_regexanswers'] = 'إجابة بتعبير نمطي في الإصدار كله';
$string['limitname_totalanswers'] = 'إجابة مقبولة في الإصدار كله';
$string['limitname_totalhints'] = 'تلميحًا في الإصدار كله';
$string['media_cuenote'] = 'تبقى الترجمات المصاحبة والفراغات الموجودة كما هي عند تغيير الوسيط. لا تُعدَّل توقيتاتها، لذا راجعها في المحرر بعد ذلك.';
$string['media_current'] = 'الوسيط الحالي';
$string['media_heading'] = 'الوسائط';
$string['media_intro'] = 'اختر الفيديو أو الصوت الذي يقوم عليه هذا التمرين. تُوقَّت الترجمات المصاحبة عليه، لذا يأتي أولاً.';
$string['media_none'] = 'لم يُحدَّد وسيط لهذا التمرين بعد.';
$string['media_othersource'] = 'مصدر آخر';
$string['media_providerhint'] = 'المزودون المعروفون: {$a}. أي عنوان آخر يُستعمل كرابط وسائط مباشر.';
$string['media_sourceurl'] = 'عنوان المصدر';
$string['media_sourceurl_help'] = 'الصق عنوان فيديو بدل رفع ملف — رابط ‏YouTube أو ‏Vimeo، أو العنوان المباشر لملف وسائط.

العنوان المُدخل هنا يحل محل الملف المرفوع. اتركه فارغاً لاستعمال الرفع أعلاه.

يُشغَّل فيديو المزود في إطاره الخاص، وهو لا يُبلّغ عن وقت التشغيل. لذا يعرض مثل هذا التمرين الترجمات المصاحبة دائماً أسفل الوسيط ولا يتوقف عند حدود الترجمة المصاحبة.

**إلى أين تذهب البيانات.** يربط إطار ‏YouTube أو ‏Vimeo متصفح كل متعلم بتلك الشركة، فتتلقى عنوان ‏IP الخاص به وبيانات جهازه. يسأل التمرين افتراضياً قبل ذلك. وإن كانت مؤسستك تشغّل خادم وسائط خاصاً بها — ‏Opencast أو ‏Panopto أو ‏Kaltura أو ما شابه — فالصق بدلاً من ذلك العنوان المباشر للملف من هناك: يُعامَل كرابط وسائط عادي، ويحافظ على موضع الترجمة المصاحبة وإعداد التوقف اللذين اخترتهما، ولا يشارك فيه أي طرف ثالث.';
$string['migratev1_acceptfindings'] = 'راجعتُ الاختلافات ({$a}) وأقبلها كاستثناء.';
$string['migratev1_activityheading'] = 'النشاط {$a}';
$string['migratev1_activitylabel'] = '{$a->name} (المعرّف {$a->id})';
$string['migratev1_approvalheading'] = 'تمت الهجرة، بانتظار المراجعة';
$string['migratev1_approvebutton'] = 'اعتماد هذه الهجرة';
$string['migratev1_approved'] = 'تم وسم الإملاء بالفيديو {$a} كمعتمَد.';
$string['migratev1_colactivity'] = 'النشاط';
$string['migratev1_colalgorithm'] = 'خوارزمية التقييم';
$string['migratev1_colcues'] = 'المقاطع';
$string['migratev1_colgaps'] = 'الفراغات';
$string['migratev1_colissues'] = 'المشكلات';
$string['migratev1_collearners'] = 'المتعلمون';
$string['migratev1_confirmdecommission'] = 'اعتماد إزالة جداول الإصدار 1 القديمة و elang.options؟ ستزيلها الترقية التالية لهذه الإضافة نهائيًا؛ وحتى ذلك الحين يمكن سحب الاعتماد. صفوف قديمة لأنشطة لم تعد موجودة، تُزال مع جداولها: {$a}.';
$string['migratev1_confirmmigrate'] = 'سيؤدي هذا إلى جدولة مهمة خلفية تكتب بيانات الإصدار 2 لكل نشاط مذكور أعلاه. تبقى جداول الإصدار 1 وعمود elang.options دون تغيير. هل تريد المتابعة؟';
$string['migratev1_decommissionapproved'] = 'تم اعتماد إزالة البيانات القديمة من الإصدار 1. ستُنفَّذ في الترقية التالية لهذه الإضافة.';
$string['migratev1_decommissionblocked'] = 'إزالة البيانات القديمة من الإصدار 1 ما زالت محظورة؛ انظر القائمة أدناه.';
$string['migratev1_decommissionblockedintro'] = 'إزالة البيانات القديمة من الإصدار 1 محظورة إلى أن يتحقق ما يلي:';
$string['migratev1_decommissionbutton'] = 'اعتماد إزالة البيانات القديمة من الإصدار 1';
$string['migratev1_decommissioned'] = 'أُزيلت البيانات القديمة من الإصدار 1 في {$a}.';
$string['migratev1_decommissionheading'] = 'إزالة البيانات القديمة من الإصدار 1';
$string['migratev1_decommissionintent'] = 'توقفت عملية الترقية أثناء إزالة {$a}. شغّل الترقية مرة أخرى: ستُكمل هذه الخطوة إذا لم يتغير شيء آخر، وإلا ستتوقف دون إزالة أي شيء.';
$string['migratev1_decommissionprogress'] = 'أُزيل بالفعل بواسطة ترقية متوقفة: {$a}. شغّل الترقية مرة أخرى لإكمالها.';
$string['migratev1_decommissionready'] = 'تمت هجرة كل أنشطة الإصدار 1 واعتمادها. يمكنك اعتماد إزالة جداول الإصدار 1 القديمة و elang.options؛ وستنفّذها الترقية التالية لهذه الإضافة نهائيًا.';
$string['migratev1_decommissionrevokebutton'] = 'سحب الاعتماد';
$string['migratev1_decommissionrevoked'] = 'تم سحب اعتماد إزالة البيانات القديمة من الإصدار 1.';
$string['migratev1_decommissionscheduled'] = 'اعتُمدت الإزالة في {$a}. ستُنفَّذ في الترقية التالية لهذه الإضافة.';
$string['migratev1_decommissionstale'] = 'اعتُمدت الإزالة في {$a}، لكن مجموعة أنشطة الإصدار 1 تغيّرت منذ ذلك الحين. لن يُنفَّذ الاعتماد؛ اسحبه واعتمد من جديد.';
$string['migratev1_heading'] = 'هجرة أنشطة الإصدار 1';
$string['migratev1_invalidlink'] = 'معرّف المقطع {$a->cueid}، الفراغ {$a->position}: {$a->url}';
$string['migratev1_legacyleft'] = 'البنى القديمة من الإصدار 1 على هذا الموقع: {$a}';
$string['migratev1_migratebutton'] = 'هجرة هذه الأنشطة';
$string['migratev1_noissues'] = 'لا شيء';
$string['migratev1_nonepending'] = 'لا توجد أنشطة من الإصدار 1 بانتظار الهجرة.';
$string['migratev1_nonependingapproval'] = 'لا توجد أنشطة مهاجَرة بانتظار المراجعة.';
$string['migratev1_notablespresent'] = 'لم يُعثر على جداول قديمة من الإصدار 1 في هذا الموقع. لا يوجد ما يُهاجَر.';
$string['migratev1_notverified'] = 'لم يُتحقق منها بعد.';
$string['migratev1_orphanedcue'] = 'id_user={$a->userid} id_cue={$a->cueid} (لا يوجد مقطع مُهاجَر مطابق)';
$string['migratev1_orphanedgap'] = 'id_user={$a->userid} id_cue={$a->cueid} position={$a->position} (لا يوجد فراغ مُهاجَر مطابق)';
$string['migratev1_parseerror'] = 'معرّف المقطع {$a->cueid} (الرقم {$a->number}): {$a->message}';
$string['migratev1_parseerrorcount'] = 'المقاطع التي تعذر تحليلها: {$a}';
$string['migratev1_pendingheading'] = 'لم تُهاجَر بعد';
$string['migratev1_queued'] = 'تمت جدولة مهمة الهجرة. ستُنفَّذ في دورة cron التالية، أو فوراً عبر admin/cli/adhoc_task.php --execute.';
$string['migratev1_reviewstale'] = 'تغيّرت الهجرة منذ آخر تحقق منها. تحقق منها مجددًا قبل الاعتماد.';
$string['migratev1_verified'] = 'تم التحقق من هجرة النشاط {$a}. راجع النتيجة أدناه.';
$string['migratev1_verifiedclean'] = 'تم التحقق: البيانات المهاجَرة تطابق مصدر الإصدار 1 دون أي اختلاف.';
$string['migratev1_verifieddiscrepancies'] = 'وجد التحقق اختلافات مقارنةً بمصدر الإصدار 1: {$a}';
$string['migratev1_verifybutton'] = 'تحقّق';
$string['migratev1_verifyfailed'] = 'تعذر التحقق من هذا النشاط: {$a}';
$string['modulename'] = 'إملاء بالفيديو';
$string['modulename_help'] = 'يتيح نشاط الإملاء بالفيديو للمتعلمين ملء الفراغات في ترجمات مصاحبة موقَّتة زمنياً أثناء مشاهدة فيديو أو الاستماع إليه.

يستورد المعلمون ملف ترجمة مصاحبة بصيغة ‏WebVTT أو ‏SubRip، ويعلّمون كلمات أو عبارات كفراغات، ويضبطون مدى صرامة مقارنة الإجابات. يعمل المتعلمون على النص مقطعاً بمقطع، ويطلبون تلميحات مُقيَّمة، ويتلقون تغذية راجعة فورية.';
$string['modulenameplural'] = 'إملاءات بالفيديو';
$string['nav_exportshort'] = 'تصدير';
$string['nav_media'] = 'الوسائط';
$string['nav_reports'] = 'المحاولات';
$string['nav_subtitles'] = 'الترجمات المصاحبة والفراغات';
$string['noinstances'] = 'لا توجد إملاءات بالفيديو في هذه الدورة.';
$string['overview_attempts'] = 'المحاولات';
$string['playbackheading'] = 'التشغيل والترجمات المصاحبة';
$string['playbackoverlayhint'] = 'تعرض الترجمة المصاحبة الموضوعة على الصورة المقطع الجاري تشغيله فقط، لذا يتوقف التشغيل دائماً عند نهاية أي مقطع ما تزال فيه فراغات لتُملأ. لا يوجد خيار هنا.';
$string['playbackproviderhint'] = 'يُشغَّل فيديو ‏YouTube أو ‏Vimeo لدى المزود في إطاره الخاص، وهو لا يُبلّغ عن وقت التشغيل. لذا يعرض هذا التمرين الترجمات المصاحبة دائماً أسفل الوسيط ولا يتوقف عند حدود الترجمة المصاحبة، مهما كان الاختيار أعلاه. أما الملفات المرفوعة وروابط الوسائط المباشرة فتحترم كلا الإعدادين.';
$string['player_check'] = 'تحقق من الإجابة';
$string['player_consentaccept'] = 'تحميل الفيديو من {$a}';
$string['player_consentdetail'] = 'يؤدي تشغيله إلى اتصال متصفحك بـ {$a}. يتلقى {$a} عنوان ‏IP الخاص بك ومعلومات عن جهازك، وقد يقرأ ملفات تعريف ارتباط سبق أن وضعها. لا يُرسَل أي شيء قبل أن تختار تحميل الفيديو.';
$string['player_consentheading'] = 'هذا الفيديو مقدَّم من {$a}';
$string['player_exitfullscreen'] = 'الخروج من ملء الشاشة';
$string['player_finish'] = 'إنهاء المحاولة';
$string['player_finished'] = 'انتهت المحاولة. الدرجة: %score%%';
$string['player_finishincomplete'] = 'الفراغات التي ما تزال فارغة: {$a}. هل تريد إنهاء المحاولة على أي حال؟';
$string['player_fullscreen'] = 'ملء الشاشة';
$string['player_gaplabel'] = 'الفراغ %gap%';
$string['player_gaplink'] = 'فتح الرابط';
$string['player_gaplinkfor'] = 'فتح الرابط: {$a}';
$string['player_hint'] = 'إظهار تلميح';
$string['player_loaderror'] = 'تعذر تحميل التمرين. يرجى إعادة تحميل الصفحة.';
$string['player_loading'] = 'جارٍ تحميل التمرين…';
$string['player_nocontent'] = 'لم يُنشر محتوى لهذا التمرين بعد. يرجى المحاولة لاحقاً.';
$string['player_novideotrack'] = 'لا يستطيع متصفحك عرض مسار الفيديو لهذا الوسيط؛ سيستمر تشغيل الصوت. يرجى إبلاغ معلمك.';
$string['player_outdatedattempt'] = 'جرى تحديث هذا التمرين منذ أن بدأت هذه المحاولة. أنت تواصل على المحتوى الأقدم؛ أنهِ هذه المحاولة للعمل على التمرين المحدَّث في المرة القادمة.';
$string['player_progress'] = 'الفراغات المُجاب عنها: {$a->done} من {$a->total}';
$string['player_ready'] = 'التمرين جاهز.';
$string['player_scorelabel'] = 'الدرجة: %score%%';
$string['player_stateaccepted'] = 'مقبولة';
$string['player_statecorrect'] = 'صحيحة';
$string['player_statehinted'] = 'استُعمل تلميح';
$string['player_statehintedwith'] = 'استُعمل تلميح: {$a}';
$string['player_stateincorrect'] = 'خاطئة';
$string['player_submitfailed'] = 'تعذر حفظ إجابتك. يرجى المحاولة مرة أخرى.';
$string['player_transcriptheading'] = 'النص';
$string['pluginadministration'] = 'إدارة الإملاء بالفيديو';
$string['pluginname'] = 'إملاء بالفيديو';
$string['privacy_metadata_elang'] = 'لكل نشاط، سجل بمن اعتمد الهجرة أحادية الاتجاه لمحتواه من الإصدار 1.x.';
$string['privacy_metadata_elang_attempt'] = 'لكل محاولة في تمرين، يخزن النشاط من قام بها ومتى وإلى أي مدى وصلت وكيف قُيِّمت.';
$string['privacy_metadata_elang_attempt_answeredgaps'] = 'عدد الفراغات التي أجاب عنها المتعلم في هذه المحاولة.';
$string['privacy_metadata_elang_attempt_attemptnumber'] = 'الرقم التسلسلي لهذه المحاولة للمستخدم والنشاط.';
$string['privacy_metadata_elang_attempt_correctgaps'] = 'عدد الفراغات التي قُبلت كصحيحة في هذه المحاولة.';
$string['privacy_metadata_elang_attempt_exactgaps'] = 'عدد الفراغات التي أُجيب عنها بتطابق حرفي تام في هذه المحاولة.';
$string['privacy_metadata_elang_attempt_hintedgaps'] = 'عدد الفراغات التي طلب المتعلم تلميحاً لها في هذه المحاولة.';
$string['privacy_metadata_elang_attempt_score'] = 'الدرجة المحققة في هذه المحاولة.';
$string['privacy_metadata_elang_attempt_state'] = 'ما إذا كانت المحاولة جارية أو منتهية أو متروكة.';
$string['privacy_metadata_elang_attempt_timefinish'] = 'وقت إنهاء المحاولة.';
$string['privacy_metadata_elang_attempt_timemodified'] = 'وقت آخر تحديث للمحاولة.';
$string['privacy_metadata_elang_attempt_timestart'] = 'وقت بدء المحاولة.';
$string['privacy_metadata_elang_attempt_totalgaps'] = 'العدد الإجمالي للفراغات في نسخة التمرين التي جرت عليها هذه المحاولة.';
$string['privacy_metadata_elang_attempt_userid'] = 'معرّف المستخدم الذي قام بالمحاولة.';
$string['privacy_metadata_elang_attempt_versionid'] = 'نسخة التمرين التي جرت عليها هذه المحاولة.';
$string['privacy_metadata_elang_check'] = 'في موقع تمت ترقيته من الإصدار 1: الإجابات التي فحصها الإصدار 1، إلى أن تُزال البيانات القديمة. خُزِّنت دون معرّف المتعلم ولا يمكن نسبتها إلى شخص.';
$string['privacy_metadata_elang_check_user'] = 'النص الذي كتبه المتعلم.';
$string['privacy_metadata_elang_migrationapproveduserid'] = 'المستخدم الذي اعتمد هجرة هذا النشاط من mod_elang ‏1.x. يُخزَّن ليبقى الاعتماد قابلاً للتدقيق.';
$string['privacy_metadata_elang_response'] = 'لكل فراغ يجيب عنه متعلم ضمن محاولة، يخزن النشاط نص الإجابة وكيفية تقييمها.';
$string['privacy_metadata_elang_response_accepted'] = 'ما إذا قُبلت الإجابة كصحيحة لهذا الفراغ.';
$string['privacy_metadata_elang_response_hintlevel'] = 'أعلى مستوى تلميح كُشف للمتعلم في هذا الفراغ.';
$string['privacy_metadata_elang_response_responsetext'] = 'النص الذي كتبه المتعلم لهذا الفراغ.';
$string['privacy_metadata_elang_response_resultstate'] = 'التصنيف الذي توصل إليه المقيّم لهذه الإجابة (تطابق تام، أو كلمة معروفة، أو خاطئة، أو فارغة).';
$string['privacy_metadata_elang_response_score'] = 'النقاط التي أسهمت بها هذه الإجابة بعد خصم التلميح إن وُجد.';
$string['privacy_metadata_elang_response_timecreated'] = 'وقت أول إرسال لهذه الإجابة.';
$string['privacy_metadata_elang_response_timemodified'] = 'وقت آخر تحديث لهذه الإجابة.';
$string['privacy_metadata_elang_response_tries'] = 'عدد مرات إرسال المتعلم إجابة لهذا الفراغ.';
$string['privacy_metadata_elang_users'] = 'في موقع تمت ترقيته من الإصدار 1: آخر تقدّم لكل متعلم في الإصدار 1، ويُحتفظ به إلى أن تُزال البيانات القديمة بعد الترحيل.';
$string['privacy_metadata_elang_users_id_user'] = 'المتعلم.';
$string['privacy_metadata_elang_users_json'] = 'ما كتبه المتعلم آخر مرة في فراغات مقطع، وما إذا استُخدمت المساعدة.';
$string['privacy_metadata_elang_version'] = 'لكل نسخة محتوى، يخزن النشاط المستخدم الذي عدّلها آخر مرة.';
$string['privacy_metadata_elang_version_usermodified'] = 'المستخدم الذي عدّل نسخة المحتوى هذه آخر مرة. يُخزَّن لتدقيق من حرّر محتوى التمرين.';
$string['privacy_metadata_v1decommissionapproval'] = 'الموافقة على مستوى الموقع على إزالة بيانات الإصدار 1، ويُحتفظ بها إلى أن تُنفَّذ الإزالة.';
$string['privacy_metadata_v1decommissionapproval_value'] = 'المسؤول الذي وافق على الإزالة، ومتى.';
$string['privacy_provider_externallink'] = 'عندما يقوم تمرين على فيديو من ‏YouTube أو ‏Vimeo، يؤدي فتحه إلى اتصال متصفح المتعلم بذلك المزود. لا يرسل الملحق شيئاً بنفسه، لكن النشاط هو ما يسبب الاتصال. وما إذا كان يحدث أصلاً يتوقف على إعداد الموقع الخاص بموافقة المزود وعلى موافقة المتعلم.';
$string['privacy_provider_ipaddress'] = 'عنوان ‏IP الذي يتصل منه متصفح المتعلم.';
$string['privacy_provider_useragent'] = 'بيانات المتصفح والجهاز التي يرسلها المتصفح.';
$string['provider_vimeo'] = 'Vimeo';
$string['provider_youtube'] = 'YouTube';
$string['providerconsent'] = 'السؤال قبل تضمين ‏YouTube أو ‏Vimeo';
$string['providerconsent_desc'] = 'التمارين القائمة على فيديو من ‏YouTube أو ‏Vimeo تعرض إشعاراً بدل الفيديو، ولا تضمّنه إلا بعد موافقة المتعلم. من دون ذلك يتلقى المزود عنوان ‏IP الخاص بالمتعلم وبيانات متصفحه بمجرد فتح الصفحة — قبل أن يضغط أحد على التشغيل. لا تعطّله إلا إذا كانت مؤسستك تحصل على هذه الموافقة في مكان آخر.';
$string['report_actions'] = 'الإجراءات';
$string['report_answered'] = 'أُجيب عنها';
$string['report_attemptnumber'] = 'المحاولة';
$string['report_back'] = 'العودة إلى كل المحاولات';
$string['report_correct'] = 'صحيحة';
$string['report_countpercent'] = '{$a->count} ({$a->percent}%)';
$string['report_delete'] = 'حذف';
$string['report_deleteconfirm'] = 'حذف هذه المحاولة وكل إجاباتها نهائياً؟ لا يمكن التراجع عن ذلك.';
$string['report_deleted'] = 'حُذفت المحاولة.';
$string['report_exact'] = 'تطابق تام';
$string['report_export'] = 'تصدير';
$string['report_filterany'] = 'الكل';
$string['report_filterapply'] = 'تطبيق المرشحات';
$string['report_filterattempt'] = 'رقم المحاولة';
$string['report_filterfrom'] = 'بدأت من';
$string['report_filterrangeerror'] = 'نهاية المدى تسبق بدايته.';
$string['report_filterreset'] = 'مسح المرشحات';
$string['report_filterstate'] = 'الحالة';
$string['report_filterto'] = 'بدأت حتى';
$string['report_filteruser'] = 'الشخص';
$string['report_finished'] = 'منتهية';
$string['report_fraction'] = '{$a->part} / {$a->total}';
$string['report_heading'] = 'المحاولات';
$string['report_hinted'] = 'مع تلميح';
$string['report_hints'] = 'مستوى التلميح';
$string['report_kpianswered'] = 'أُجيب عنها';
$string['report_kpiattempts'] = 'المحاولات المعروضة';
$string['report_kpiaverage'] = 'متوسط الدرجة (المنتهية)';
$string['report_kpicorrect'] = 'مقبولة';
$string['report_kpiexact'] = 'صحيحة تماماً';
$string['report_kpifinished'] = 'منتهية';
$string['report_kpihinted'] = 'استعملت تلميحاً';
$string['report_kpihintedgaps'] = 'احتاجت تلميحاً';
$string['report_noattempts'] = 'لا توجد محاولات بعد.';
$string['report_nogaps'] = 'النسخة التي جرت عليها هذه المحاولة لا تحتوي على فراغات.';
$string['report_nomatchingattempts'] = 'لا توجد محاولة تطابق هذه المرشحات.';
$string['report_noresponse'] = 'بلا إجابة';
$string['report_noscope'] = 'لست عضوًا في أي مجموعة يُسمح لك برؤية محاولاتها في هذا النشاط، لذلك لا تُعرض أي محاولات.';
$string['report_response'] = 'الإجابة';
$string['report_result_empty'] = 'فارغة';
$string['report_result_exact'] = 'تطابق تام';
$string['report_result_incorrect'] = 'خاطئة';
$string['report_result_wordrecognized'] = 'معروفة';
$string['report_score'] = 'الدرجة';
$string['report_solution'] = 'الحل';
$string['report_started'] = 'بدأت';
$string['report_state'] = 'الحالة';
$string['report_state_abandoned'] = 'متروكة';
$string['report_state_finished'] = 'منتهية';
$string['report_state_inprogress'] = 'جارية';
$string['report_tries'] = 'المحاولات';
$string['report_user'] = 'الشخص';
$string['report_view'] = 'عرض';
$string['reports'] = 'التقارير';
$string['resetattempts'] = 'حذف كل محاولات المتعلمين وإجاباتهم';
$string['restore_learnerdataskipped'] = 'سجلات المتعلمين التي لم تُستعَد: {$a->count}. {$a->reason}';
$string['restore_reason_content'] = 'يخالف المحتوى قواعد المحتوى (الحدود أو الأوقات أو المواضع أو الخصومات أو التعابير النمطية).';
$string['restore_reason_duplicatekey'] = 'يحتوي المحتوى على مفتاح مقطع أو مفتاح فراغ أو مستوى تلميح مكرر.';
$string['restore_reason_extradraft'] = 'لا يمكن أن يكون للنشاط إلا مسودة واحدة.';
$string['restore_reason_foreigngap'] = 'الفراغ المُجاب عنه لا ينتمي إلى نسخة المحاولة.';
$string['restore_reason_inconsistentattempt'] = 'عدّادات المحاولة لا تطابق نسختها.';
$string['restore_reason_media'] = 'لا تستوفي الوسائط قواعد الوسائط.';
$string['restore_reason_notpublishable'] = 'النسخة معلَّمة على أنها منشورة لكن لا يمكن نشرها.';
$string['restore_reason_regex'] = 'يستخدم المحتوى إجابات بتعابير نمطية لا يُسمح لك باستخدامها في هذا النشاط.';
$string['restore_reason_structure'] = 'البيانات تالفة.';
$string['restore_reason_unmappeduser'] = 'المتعلم غير مشمول في الاستعادة.';
$string['restore_reason_unmappedversion'] = 'لم تُستعَد نسخة التمرين الخاصة بالمحاولة.';
$string['restore_scalemissing'] = 'المقياس المستخدم لتقدير «{$a}» غير موجود في النسخة الاحتياطية. استُعيد النشاط دون تقدير؛ اختر نوع تقدير في إعداداته.';
$string['restore_unpublished'] = 'استُعيد النشاط «{$a}» دون نسخة منشورة. سيراه المتعلمون بمجرد نشر نسخة.';
$string['restore_versionrejected'] = 'لم تُستعَد النسخة {$a->version}. {$a->reason}';
$string['solutionavailability'] = 'نص الحل للمتعلمين';
$string['solutionavailability_aftersubmission'] = 'بعد إنهاء المحاولة';
$string['solutionavailability_always'] = 'في أي وقت';
$string['solutionavailability_help'] = 'متى يمكن للمتعلمين تنزيل النص الكامل مع إظهار حل كل فراغ.

* أبداً — المعلمون وحدهم يمكنهم تنزيله.
* بعد إنهاء المحاولة — يمكن للمتعلم تنزيله بعد أن ينهي محاولة على الإصدار الحالي من التمرين؛ انظر أيضًا «إتاحة الحل بعد».
* في أي وقت — يمكن للمتعلم تنزيله قبل الإجابة أيضاً.

يمكن للمعلمين تنزيله دائماً بصرف النظر عن هذا الإعداد.';
$string['solutionavailability_never'] = 'أبداً';
$string['solutionrelease'] = 'إتاحة الحل بعد';
$string['solutionrelease_final'] = 'آخر محاولة مسموح بها';
$string['solutionrelease_finished'] = 'أي محاولة منتهية';
$string['solutionrelease_help'] = 'ينطبق عندما يُسمح للمتعلمين بالحصول على النص الكامل بعد محاولتهم.

* أي محاولة منتهية — بمجرد أن ينهي المتعلم محاولة على الإصدار الحالي. يناسب التدريب: قراءة الحل ثم المحاولة مجددًا أمر مقصود.
* آخر محاولة مسموح بها — فقط بعد أن يستنفد المتعلم كل المحاولات المسموح بها ولا تكون لديه محاولة جارية، فلا يمكن أن تليها محاولة أخرى. يناسب التقييم؛ ويتطلب عددًا محدودًا من المحاولات.

لا تُتيح محاولة على إصدار سابق من التمرين حلَّ إصدار أحدث أبدًا.';
$string['subplugintype_elangscript'] = 'معالج النصوص البرمجية';
$string['subplugintype_elangscript_plural'] = 'معالجات النصوص البرمجية';
$string['subtitleposition'] = 'عرض الترجمات المصاحبة';
$string['subtitleposition_below'] = 'أسفل الوسيط';
$string['subtitleposition_help'] = 'أين تُعرض الترجمات المصاحبة التفاعلية.

* أسفل الوسيط — يظهر النص كاملاً تحت الوسيط في منطقة تمرير خاصة به، متتبعاً التشغيل.
* على الوسيط، أسفل أو أعلى — يُرسم المقطع الجاري تشغيله فقط فوق الوسيط.

الوسيط الصوتي وحده لا صورة له ليُرسم عليها، لذا يستعمل دائماً العرض أسفل الوسيط. يبقى الإعداد نفسه محفوظاً، ويسري من جديد حالما يستعمل النشاط فيديو.';
$string['subtitleposition_overlaybottom'] = 'على الوسيط — الأسفل';
$string['subtitleposition_overlaytop'] = 'على الوسيط — الأعلى';
$string['task_migratev1_block'] = 'جارٍ هجرة أنشطة الإصدار 1: في هذا التشغيل {$a->block}، والمعلّق إجمالًا {$a->pending}.';
$string['task_migratev1_blockdone'] = 'اكتملت الكتلة: نجح: {$a->succeeded}، فشل: {$a->failed}.';
$string['task_migratev1_failed'] = 'elang {$a->id}: فشل — {$a->message}';
$string['task_migratev1_migrated'] = 'elang {$a->id}: تمت الهجرة (المقاطع: {$a->cues}، الفراغات: {$a->gaps}، المحاولات: {$a->attempts}، الإجابات: {$a->responses}، ملفات الوسائط: {$a->media}، ملفات صورة الغلاف: {$a->posters}، أخطاء التحليل: {$a->parseerrors}، الروابط غير الصالحة: {$a->invalidlinks}، الإجابات اليتيمة: {$a->orphaned})';
$string['task_migratev1_requeued'] = 'لا تزال هناك أنشطة معلّقة؛ جُدولت كتلة أخرى.';
$string['task_migratev1activities'] = 'هجرة أنشطة الإصدار 1';
$string['transcriptheading'] = 'النص للمتعلمين';
$string['upgrade_v1approvaladopted'] = 'mod_elang: أصبحت إزالة البيانات القديمة من الإصدار 1 الجارية تربط الآن أيضًا النسخ المُهاجَرة.';
$string['upgrade_v1notremoved_blocked'] = 'mod_elang: لم تُنفَّذ الإزالة المعتمدة للبيانات القديمة من الإصدار 1: هناك ما يمنعها. راجع صفحة هجرة الإصدار 1.';
$string['upgrade_v1notremoved_busy'] = 'mod_elang: لم تُنفَّذ الإزالة المعتمدة للبيانات القديمة من الإصدار 1: كانت خطوة أخرى من هجرة الإصدار 1 قيد التشغيل. ستُنفَّذ في الترقية التالية.';
$string['upgrade_v1notremoved_stale'] = 'mod_elang: لم تُنفَّذ الإزالة المعتمدة للبيانات القديمة من الإصدار 1: تغيّر منذ الاعتماد: {$a}. اسحب الاعتماد واعتمد من جديد بعد المراجعة.';
$string['upgrade_v1removed'] = 'mod_elang: أُزيلت البيانات القديمة من الإصدار 1 ({$a}).';
$string['upgrade_v1signoffsreview'] = 'mod_elang: اعتمادات هجرة الإصدار 1 التي لا تحمل خلاصة مراجعة تحتاج إلى مراجعة جديدة: {$a->count} (المعرّفات: {$a->ids})';
$string['validate_cueafterend'] = '{$a->where}: ينتهي عند {$a->endtime} مللي ثانية، بعد الوسيط ({$a->duration} مللي ثانية). لا يمكن للتشغيل الوصول إليه أبداً.';
$string['validate_cueendbeforestart'] = '{$a}: النهاية ليست بعد البداية.';
$string['validate_cuewhere'] = 'المقطع {$a->sortorder} ‏({$a->cuekey})';
$string['validate_emptysolution'] = 'الحل الخاص بـ {$a} فارغ.';
$string['validate_hintlevels'] = 'مستويات التلميح الخاصة بـ {$a} ليست تسلسلاً متصلاً يبدأ من 1.';
$string['validate_negativetime'] = '{$a}: وقت البداية يسبق بداية التسجيل.';
$string['validate_nocues'] = 'لا تحتوي النسخة على مقاطع.';
$string['validate_nogaps'] = 'لا تحتوي النسخة على فراغات للإجابة عنها.';
$string['validate_nonpositivelength'] = 'يجب أن يكون طول الأحرف الخاص بـ {$a} موجباً.';
$string['validate_rangeoutside'] = 'يقع مدى الأحرف الخاص بـ {$a} خارج نصه.';
$string['validate_rangeoverlap'] = 'يتداخل مدى الأحرف الخاص بـ {$a} مع فراغ آخر.';
$string['validate_unknownalgorithm'] = 'خوارزمية التقييم «{$a->algorithm}» الخاصة بـ {$a->where} غير معروفة.';
$string['validate_where'] = 'الفراغ {$a->gapkey} في المقطع {$a->cuekey}';
$string['verify_algorithmmismatch'] = 'الفراغ {$a->gapkey}: خوارزمية التقييم هي «{$a->actual}»، والمتوقع «{$a->expected}».';
$string['verify_attemptcount'] = 'عدد المحاولات المهاجَرة هو {$a->actual}، والمتوقع {$a->expected} متعلماً مختلفاً من الإصدار 1.x.';
$string['verify_jarothreshold'] = 'عتبة مقارنة الإجابات هي {$a->actual}، والمتوقع {$a->expected}.';
$string['verify_missingattempt'] = 'المستخدم {$a}: كانت متوقعة محاولة مهاجَرة، ولم يُعثر على أي منها.';
$string['verify_missingcue'] = 'المقطع {$a}: المقطع المهاجَر مفقود.';
$string['verify_missinggap'] = 'الفراغ {$a}: الفراغ المهاجَر مفقود.';
$string['verify_missinghint'] = 'الفراغ {$a}: سمح الإصدار 1 بالمساعدة هنا، لكن لم تُهاجَر أي تلميحة.';
$string['verify_nosource'] = 'صفوف المصدر من الإصدار 1 لهذا النشاط لم تعد موجودة، لذا لم يمكن مقارنة أي شيء.';
$string['verify_orphancue'] = 'المقطع {$a}: لم يُعثر على مقطع مقابل في الإصدار 1.';
$string['verify_orphangap'] = 'الفراغ {$a}: لم يُعثر على فراغ مقابل في الإصدار 1.';
$string['verify_rangemismatch'] = 'الفراغ {$a}: مدى الأحرف لا يطابق مصدر الإصدار 1.';
$string['verify_responsecount'] = 'المستخدم {$a->userid}: عدد الإجابات المهاجَرة هو {$a->actual}، والمتوقع {$a->expected}.';
$string['verify_solutionmismatch'] = 'الفراغ {$a->gapkey}: الحل هو «{$a->actual}»، والمتوقع «{$a->expected}».';
$string['verify_transcriptmismatch'] = 'المقطع {$a}: النص لا يطابق مصدر الإصدار 1.';
$string['verify_unexpectedhint'] = 'الفراغ {$a}: منع الإصدار 1 المساعدة هنا، لكن تمت هجرة تلميحة.';
