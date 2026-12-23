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

namespace mod_elang\local\domain;

use mod_elang\local\media\provider_registry;

/**
 * The one media policy every channel enforces: form, web service, migration,
 * restore and publishing.
 *
 * A version's medium is one of four kinds, and each kind allows exactly one
 * combination of columns and files:
 *
 *  - none: no URL, no provider, no media or poster file. A version without a
 *    medium is a supported mode (a transcript-only exercise) and may be
 *    published.
 *  - file: exactly one media file whose content is audio or video, at most one
 *    poster whose content is a raster image; no URL or provider.
 *  - url: an absolute http(s) URL with a host; no provider, no files.
 *  - provider: a provider on the allowlist and its normalised reference; no
 *    URL, no files.
 *
 * File types are decided from the bytes, not from the file name, the picker or
 * a client-supplied MIME hint, so an HTML or SVG document renamed to .mp4 is
 * refused before it reaches a file area. The plugin never fetches an external
 * URL on the server: URL and provider media are loaded by the learner's
 * browser, and the provider embed only after the consent the player asks for.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class media_policy {
    /** @var string[] The kinds a version's medium may have; '' is no medium. */
    public const KINDS = ['', 'file', 'url', 'provider'];

    /** @var int Longest accepted direct media URL, in characters. */
    public const MAX_URL_LENGTH = 2048;

    /** @var int Longest accepted media duration, in seconds (one day). */
    public const MAX_DURATION = 86400;

    /** @var string[] Content types accepted in the media area. */
    public const MEDIA_TYPES = [
        'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime', 'video/x-m4v',
        'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/ogg', 'audio/webm', 'audio/wav', 'audio/x-wav',
        'audio/aac', 'audio/x-hx-aac-adts', 'audio/flac', 'audio/x-flac', 'application/ogg',
    ];

    /** @var string[] Content types accepted in the poster area. SVG is deliberately absent. */
    public const POSTER_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /**
     * Whether a string is an absolute http(s) URL with a host and nothing a
     * browser would interpret differently from the server.
     *
     * @param string $url The candidate URL
     * @return bool
     */
    public static function is_http_url(string $url): bool {
        if ($url === '' || \core_text::strlen($url) > self::MAX_URL_LENGTH || !mb_check_encoding($url, 'UTF-8')) {
            return false;
        }
        // Whitespace and control characters split or hide parts of a URL in a
        // browser; a backslash is read as a slash by some of them.
        if (preg_match('~[\x00-\x20\x7f\\\\]~', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }
        // Credentials in a media link would be handed to every learner.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        return (bool) preg_match('~^(\[[0-9a-f:.]+\]|[\p{L}\p{N}](?:[\p{L}\p{N}.-]*[\p{L}\p{N}])?)$~iu', $parts['host']);
    }

    /**
     * File-manager options for the media area.
     *
     * @param int $maxbytes Size limit in bytes, 0 for the site/course limit
     * @return array<string, mixed>
     */
    public static function media_file_options(int $maxbytes = 0): array {
        return ['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => $maxbytes, 'accepted_types' => ['video', 'audio']];
    }

    /**
     * File-manager options for the poster area.
     *
     * @param int $maxbytes Size limit in bytes, 0 for the site/course limit
     * @return array<string, mixed>
     */
    public static function poster_file_options(int $maxbytes = 0): array {
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => $maxbytes,
            'accepted_types' => ['.jpg', '.jpeg', '.png', '.gif', '.webp'],
        ];
    }

    /**
     * The upload size limit of an activity's course, the site limit included.
     *
     * @param int $courseid The course
     * @return int Bytes
     */
    public static function max_bytes(int $courseid): int {
        global $CFG, $DB;
        $coursebytes = (int) $DB->get_field('course', 'maxbytes', ['id' => $courseid]);
        return (int) get_max_upload_file_size((int) ($CFG->maxbytes ?? 0), $coursebytes);
    }

    /**
     * Check and normalise a requested medium before anything is stored.
     *
     * The result holds exactly the columns the kind allows; everything else is
     * null. Provider references come back normalised, so the stored value is
     * the same whichever link form the author pasted.
     *
     * @param mixed[] $media kind, url, provider, providerref, mime, duration
     * @return array{kind: string, url: ?string, provider: ?string, providerref: ?string, mime: ?string, duration: ?int}
     * @throws \moodle_exception When the medium violates the policy
     */
    public static function normalise(array $media): array {
        $kind = (string) ($media['kind'] ?? '');
        if (!in_array($kind, self::KINDS, true)) {
            throw new \moodle_exception('error_invalidmediakind', 'mod_elang');
        }
        $result = ['kind' => $kind, 'url' => null, 'provider' => null, 'providerref' => null, 'mime' => null, 'duration' => null];

        $duration = $media['duration'] ?? 0;
        if (!is_numeric($duration) || (int) $duration < 0 || (int) $duration > self::MAX_DURATION) {
            throw new \moodle_exception('error_invalidmediaduration', 'mod_elang');
        }
        $result['duration'] = (int) $duration > 0 ? (int) $duration : null;

        $mime = trim((string) ($media['mime'] ?? ''));
        if ($mime !== '' && !preg_match('~^(audio|video)/[a-z0-9][a-z0-9.+-]{0,60}$~', $mime)) {
            throw new \moodle_exception('error_invalidmediamime', 'mod_elang');
        }

        if ($kind === 'url') {
            $url = trim((string) ($media['url'] ?? ''));
            if (!self::is_http_url($url)) {
                throw new \moodle_exception('error_invalidsourceurl', 'mod_elang');
            }
            $result['url'] = $url;
            $result['mime'] = $mime !== '' ? $mime : null;
        } else if ($kind === 'provider') {
            $provider = (string) ($media['provider'] ?? '');
            if (!provider_registry::is_known($provider)) {
                throw new \moodle_exception('error_unknownmediaprovider', 'mod_elang', '', s($provider));
            }
            $reference = provider_registry::normalise_reference($provider, (string) ($media['providerref'] ?? ''));
            if ($reference === null) {
                throw new \moodle_exception('error_invalidproviderref', 'mod_elang', '', s((string) ($media['providerref'] ?? '')));
            }
            $result['provider'] = $provider;
            $result['providerref'] = $reference;
            $result['mime'] = null;
        } else if ($kind === '') {
            $result['duration'] = null;
        }
        // For file media the MIME type is taken from the stored file, never
        // from the request; see check_draft_files().

        return $result;
    }

    /**
     * Check the current user's draft areas before they are copied into a
     * version: at most one file each, inside the size limit, of an allowed
     * content type.
     *
     * Only the current user's own draft areas can be read here (Moodle keys
     * them by the user context), so nothing of anyone else's is ever copied.
     * A draft item id that exists only in someone else's user context is
     * refused outright rather than read as "empty" — an empty area would clear
     * the medium. Moodle does not record unused item ids, so an id that exists
     * nowhere cannot be told apart from an own area left empty; that case is
     * treated as empty, which is what the upload form sends when the author
     * removed the file.
     *
     * @param int $mediadraftid Draft item id of the media upload, 0 for none
     * @param int $posterdraftid Draft item id of the poster upload, 0 for none
     * @param int $maxbytes Size limit in bytes, 0 for none
     * @return string|null The media file's content type, or null when the media draft is empty
     * @throws \moodle_exception When a draft violates the policy
     */
    public static function check_draft_files(int $mediadraftid, int $posterdraftid, int $maxbytes): ?string {
        global $USER;

        $usercontextid = (int) \context_user::instance((int) $USER->id)->id;
        $mediatype = self::draft_file_type($usercontextid, $mediadraftid, self::MEDIA_TYPES, 'error_invalidmediafile', $maxbytes);
        self::draft_file_type($usercontextid, $posterdraftid, self::POSTER_TYPES, 'error_invalidposterfile', $maxbytes);
        return $mediatype;
    }

    /**
     * Check one of the current user's draft areas and return the type of its file.
     *
     * @param int $usercontextid The current user's context id
     * @param int $draftid The draft item id, 0 or less for none
     * @param string[] $types The allowed MIME types
     * @param string $error The string id to use for a file of another type
     * @param int $maxbytes The size limit, 0 for none
     * @return string|null The detected type of the single file, null for an empty or missing area
     * @throws \moodle_exception When the area is foreign, holds several files or a file is refused
     */
    private static function draft_file_type(int $usercontextid, int $draftid, array $types, string $error, int $maxbytes): ?string {
        if ($draftid <= 0) {
            return null;
        }
        if (self::is_foreign_draft($draftid, $usercontextid)) {
            throw new \moodle_exception('error_foreigndraftarea', 'mod_elang');
        }
        $files = get_file_storage()->get_area_files($usercontextid, 'user', 'draft', $draftid, 'id', false);
        if (count($files) > 1) {
            throw new \moodle_exception('error_toomanymediafiles', 'mod_elang');
        }
        $file = reset($files);
        if ($file === false) {
            return null;
        }
        if ($maxbytes > 0 && $file->get_filesize() > $maxbytes) {
            throw new \moodle_exception('error_mediafiletoolarge', 'mod_elang', '', display_size($maxbytes));
        }
        $type = self::content_type($file);
        if (!in_array($type, $types, true)) {
            throw new \moodle_exception($error, 'mod_elang');
        }
        return $type;
    }

    /**
     * Whether a draft item id is in use only in other users' draft areas.
     *
     * @param int $draftid The draft item id
     * @param int $usercontextid The current user's context id
     * @return bool
     */
    private static function is_foreign_draft(int $draftid, int $usercontextid): bool {
        global $DB;
        $where = "component = 'user' AND filearea = 'draft' AND itemid = :itemid";
        $params = ['itemid' => $draftid, 'own' => $usercontextid];
        return !$DB->record_exists_select('files', "$where AND contextid = :own", $params)
            && $DB->record_exists_select('files', "$where AND contextid <> :own", $params);
    }

    /**
     * The content type of a stored file, read from its first bytes.
     *
     * @param \stored_file $file The file
     * @return string The detected type, or an empty string when unknown
     */
    public static function content_type(\stored_file $file): string {
        if ($file->get_filesize() === 0) {
            return '';
        }
        $handle = $file->get_content_file_handle();
        if (!$handle) {
            return '';
        }
        $head = (string) fread($handle, 8192);
        fclose($handle);
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($head);
        return is_string($type) ? strtolower($type) : '';
    }

    /**
     * Whether a file may be served from a media or poster area.
     *
     * Checked at delivery as a second line, on both what Moodle recorded and
     * what the bytes are: a file whose recorded type is allowed but whose
     * content is HTML, SVG or script — a spoofed type, however it got into the
     * area — is never sent. The browser receives the recorded (allowed) type
     * together with nosniff, so it does not second-guess it either.
     *
     * @param string $filearea media or poster
     * @param \stored_file $file The file
     * @return bool
     */
    public static function is_servable(string $filearea, \stored_file $file): bool {
        $types = $filearea === 'poster' ? self::POSTER_TYPES : self::MEDIA_TYPES;
        $allowed = array_merge($types, self::EXTENSION_TYPES[$filearea] ?? []);
        return in_array(strtolower((string) $file->get_mimetype()), $allowed, true)
            && in_array(self::content_type($file), $types, true);
    }

    /** @var array<string, string[]> Extension-derived types Moodle records for allowed media that libmagic names differently. */
    private const EXTENSION_TYPES = [
        'media' => ['audio/mp3', 'audio/x-mpeg', 'audio/m4a', 'video/mpeg', 'audio/x-ogg', 'video/x-ogg'],
        'poster' => ['image/pjpeg'],
    ];

    /**
     * Throw unless a stored version's medium is one of the allowed combinations.
     *
     * Used when a version is published and when one is restored: neither may
     * leave a medium the authoring channels would have refused.
     *
     * @param \stdClass $version The elang_version record
     * @param int $contextid The activity's module context id
     * @return void
     * @throws \moodle_exception When the medium violates the policy
     */
    public static function assert_version_media(\stdClass $version, int $contextid): void {
        $kind = (string) ($version->mediakind ?? '');
        $normalised = self::normalise([
            'kind' => $kind,
            'url' => (string) ($version->mediaurl ?? ''),
            'provider' => (string) ($version->mediaprovider ?? ''),
            'providerref' => (string) ($version->mediaproviderref ?? ''),
            'mime' => $kind === 'file' ? '' : (string) ($version->mediamime ?? ''),
            'duration' => (int) ($version->mediaduration ?? 0),
        ]);
        if ($kind === 'provider' && $normalised['providerref'] !== (string) $version->mediaproviderref) {
            throw new \moodle_exception('error_invalidproviderref', 'mod_elang', '', s((string) $version->mediaproviderref));
        }
        foreach (['url' => 'mediaurl', 'provider' => 'mediaprovider', 'providerref' => 'mediaproviderref'] as $key => $column) {
            if ($normalised[$key] === null && (string) ($version->$column ?? '') !== '') {
                throw new \moodle_exception('error_mediacombination', 'mod_elang');
            }
        }

        $fs = get_file_storage();
        $media = $fs->get_area_files($contextid, 'mod_elang', 'media', (int) $version->id, 'id', false);
        $posters = $fs->get_area_files($contextid, 'mod_elang', 'poster', (int) $version->id, 'id', false);
        if ($kind !== 'file') {
            if (!empty($media) || !empty($posters)) {
                throw new \moodle_exception('error_mediacombination', 'mod_elang');
            }
            return;
        }
        if (count($media) !== 1 || count($posters) > 1) {
            throw new \moodle_exception('error_toomanymediafiles', 'mod_elang');
        }
        // The same size limit as an upload into this course: a restore into a
        // course with a smaller limit, or a version published after the limit
        // was lowered, cannot carry a file the course would refuse today.
        $coursecontext = \context::instance_by_id($contextid)->get_course_context(false);
        $maxbytes = $coursecontext ? self::max_bytes((int) $coursecontext->instanceid) : 0;
        foreach ($media as $file) {
            self::assert_size($file, $maxbytes);
            if (!in_array(self::content_type($file), self::MEDIA_TYPES, true)) {
                throw new \moodle_exception('error_invalidmediafile', 'mod_elang');
            }
        }
        foreach ($posters as $file) {
            self::assert_size($file, $maxbytes);
            if (!in_array(self::content_type($file), self::POSTER_TYPES, true)) {
                throw new \moodle_exception('error_invalidposterfile', 'mod_elang');
            }
        }
    }

    /**
     * Refuse a file above the size limit.
     *
     * @param \stored_file $file The file
     * @param int $maxbytes The limit, 0 for none
     * @return void
     */
    private static function assert_size(\stored_file $file, int $maxbytes): void {
        if ($maxbytes > 0 && $file->get_filesize() > $maxbytes) {
            throw new \moodle_exception('error_mediafiletoolarge', 'mod_elang', '', display_size($maxbytes));
        }
    }
}
