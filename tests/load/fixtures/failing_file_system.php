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

namespace mod_elang\load;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filestorage/file_system.php');
require_once($CFG->libdir . '/filestorage/file_system_filedir.php');

/**
 * Moodle's own file system with switchable failures, for the restart tests (#52).
 *
 * Installed through $CFG->alternative_file_system_class, the documented hook
 * for a different file system: no plugin code is changed or mocked. Each
 * failure is armed for a number of calls and fires inside the real File API
 * call chain, exactly where a full disk, a lost NFS mount or a broken object
 * store would surface.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class failing_file_system extends \file_system_filedir {
    /** @var int Further remove_file() calls that fail. */
    public static $failremovals = 0;

    /** @var int Further content reads of a draft-area file that fail. */
    public static $faildraftreads = 0;

    /** @var int Failures that actually fired. */
    public static $fired = 0;

    /**
     * Disarm every failure.
     *
     * @return void
     */
    public static function reset(): void {
        self::$failremovals = 0;
        self::$faildraftreads = 0;
        self::$fired = 0;
    }

    /**
     * Fail while a file's content is moved out of the pool.
     *
     * @param string $contenthash The content hash
     * @return void
     */
    public function remove_file($contenthash) {
        if (self::$failremovals > 0) {
            self::$failremovals--;
            self::$fired++;
            throw new \file_exception('storedfileproblem', 'injected: file system unavailable');
        }
        parent::remove_file($contenthash);
    }

    /**
     * Fail while the content of an uploaded (draft-area) file is read.
     *
     * @param \stored_file $file The file
     * @param int $type The handle type
     * @return resource
     */
    public function get_content_file_handle(\stored_file $file, $type = \stored_file::FILE_HANDLE_FOPEN) {
        if (self::$faildraftreads > 0 && $file->get_component() === 'user' && $file->get_filearea() === 'draft') {
            self::$faildraftreads--;
            self::$fired++;
            throw new \file_exception('storedfileproblem', 'injected: file system unavailable');
        }
        return parent::get_content_file_handle($file, $type);
    }
}
