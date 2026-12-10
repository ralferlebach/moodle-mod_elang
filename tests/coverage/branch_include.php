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
 * Serve branch-instrumented copies of the plugin's PHP files on include (#49 AK1).
 *
 * Loaded through auto_prepend_file in a measurement run only (PHPUnit in
 * CI or locally; see tests/coverage/branches.php). When ELANG_BRANCH_INCLUDE
 * names the include map written by "branches.php instrument", PHP's file://
 * stream wrapper is replaced by one that, for include and require only
 * (STREAM_OPEN_FOR_INCLUDE), opens the instrumented copy instead of the
 * original. The included file keeps its original path, so __FILE__, __DIR__
 * and the line coverage of the same run are those of the original. Every
 * other access — tests that read a source file as text, Moodle's own file
 * handling — gets the untouched original. Nothing is rewritten on disk.
 *
 * Without the variable this file does nothing.
 *
 * Not part of the plugin: excluded from release archives by .gitattributes.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Runs before Moodle: no config.php, no MOODLE_INTERNAL.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod

if (!class_exists('mod_elang_branch_include', false)) {
    /**
     * file:// wrapper that swaps in instrumented copies on include.
     *
     * Every operation unregisters the wrapper, does the native operation and
     * registers it again, so code inside behaves exactly like PHP's own.
     *
     * @package    mod_elang
     * @copyright  2026 Ralf Erlebach
     * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
     */
    final class mod_elang_branch_include {
        /** @var int PHP's STREAM_OPEN_FOR_INCLUDE flag (main/php_streams.h); not exposed as a constant. */
        private const OPEN_FOR_INCLUDE = 0x00000080;

        /** @var array<string,string> original real path => instrumented copy */
        public static $map = [];
        /** @var resource|null set by PHP for stream contexts */
        public $context;
        /** @var resource|null */
        private $handle;

        /**
         * Install the wrapper when the environment asks for it.
         *
         * @return void
         */
        public static function install(): void {
            $mapfile = getenv('ELANG_BRANCH_INCLUDE');
            if (!is_string($mapfile) || $mapfile === '' || !is_readable($mapfile)) {
                return;
            }
            $map = json_decode((string) file_get_contents($mapfile), true);
            if (!is_array($map)) {
                return;
            }
            self::$map = $map;
            stream_wrapper_unregister('file');
            stream_wrapper_register('file', self::class);
        }

        /**
         * Run a native file operation.
         *
         * @param callable $operation
         * @return mixed
         */
        private static function native(callable $operation) {
            stream_wrapper_restore('file');
            try {
                return $operation();
            } finally {
                stream_wrapper_unregister('file');
                stream_wrapper_register('file', self::class);
            }
        }

        /**
         * Open a file; include/require of a mapped file opens its instrumented copy.
         *
         * @param string $path
         * @param string $mode
         * @param int $options
         * @param string|null $openedpath
         * @return bool
         */
        public function stream_open(string $path, string $mode, int $options, ?string &$openedpath): bool {
            $target = $path;
            if ($options & self::OPEN_FOR_INCLUDE) {
                $real = self::native(static fn() => realpath($path));
                if ($real !== false && isset(self::$map[$real])) {
                    $target = self::$map[$real];
                }
            }
            $usepath = (bool) ($options & STREAM_USE_PATH);
            $context = $this->context;
            $this->handle = self::native(static fn() => $context
                ? @fopen($target, $mode, $usepath, $context) : @fopen($target, $mode, $usepath));
            return $this->handle !== false;
        }

        /**
         * Read.
         *
         * @param int $count
         * @return string|false
         */
        public function stream_read(int $count) {
            return self::native(fn() => fread($this->handle, $count));
        }

        /**
         * Write.
         *
         * @param string $data
         * @return int|false
         */
        public function stream_write(string $data) {
            return self::native(fn() => fwrite($this->handle, $data));
        }

        /**
         * End of file.
         *
         * @return bool
         */
        public function stream_eof(): bool {
            return self::native(fn() => feof($this->handle));
        }

        /**
         * Close.
         *
         * @return void
         */
        public function stream_close(): void {
            self::native(fn() => fclose($this->handle));
        }

        /**
         * Flush.
         *
         * @return bool
         */
        public function stream_flush(): bool {
            return self::native(fn() => fflush($this->handle));
        }

        /**
         * Seek.
         *
         * @param int $offset
         * @param int $whence
         * @return bool
         */
        public function stream_seek(int $offset, int $whence = SEEK_SET): bool {
            return self::native(fn() => fseek($this->handle, $offset, $whence) === 0);
        }

        /**
         * Tell.
         *
         * @return int|false
         */
        public function stream_tell() {
            return self::native(fn() => ftell($this->handle));
        }

        /**
         * Stat of the open stream.
         *
         * @return array|false
         */
        public function stream_stat() {
            return self::native(fn() => fstat($this->handle));
        }

        /**
         * Lock.
         *
         * @param int $operation
         * @return bool
         */
        public function stream_lock(int $operation): bool {
            return self::native(fn() => $operation === 0 ? true : flock($this->handle, $operation));
        }

        /**
         * Truncate.
         *
         * @param int $size
         * @return bool
         */
        public function stream_truncate(int $size): bool {
            return self::native(fn() => ftruncate($this->handle, $size));
        }

        /**
         * Stream options.
         *
         * @param int $option
         * @param int $arg1
         * @param int|null $arg2
         * @return bool
         */
        public function stream_set_option(int $option, int $arg1, ?int $arg2): bool {
            return self::native(function () use ($option, $arg1, $arg2): bool {
                switch ($option) {
                    case STREAM_OPTION_BLOCKING:
                        return stream_set_blocking($this->handle, (bool) $arg1);
                    case STREAM_OPTION_READ_TIMEOUT:
                        return stream_set_timeout($this->handle, $arg1, (int) $arg2);
                    case STREAM_OPTION_WRITE_BUFFER:
                        return stream_set_write_buffer($this->handle, (int) $arg2) === 0;
                    default:
                        return false;
                }
            });
        }

        /**
         * Underlying resource.
         *
         * @param int $castas
         * @return resource|false
         */
        public function stream_cast(int $castas) {
            return $this->handle;
        }

        /**
         * Metadata (touch, chmod, chown, chgrp).
         *
         * @param string $path
         * @param int $option
         * @param mixed $value
         * @return bool
         */
        public function stream_metadata(string $path, int $option, $value): bool {
            return self::native(static function () use ($path, $option, $value): bool {
                switch ($option) {
                    case STREAM_META_TOUCH:
                        return touch($path, ...((array) $value));
                    case STREAM_META_OWNER_NAME:
                    case STREAM_META_OWNER:
                        return chown($path, $value);
                    case STREAM_META_GROUP_NAME:
                    case STREAM_META_GROUP:
                        return chgrp($path, $value);
                    case STREAM_META_ACCESS:
                        return chmod($path, $value);
                    default:
                        return false;
                }
            });
        }

        /**
         * Stat by path.
         *
         * @param string $path
         * @param int $flags
         * @return array|false
         */
        public function url_stat(string $path, int $flags) {
            return self::native(static function () use ($path, $flags) {
                if ($flags & STREAM_URL_STAT_QUIET) {
                    return @(($flags & STREAM_URL_STAT_LINK) ? lstat($path) : stat($path));
                }
                return ($flags & STREAM_URL_STAT_LINK) ? lstat($path) : stat($path);
            });
        }

        /**
         * Delete.
         *
         * @param string $path
         * @return bool
         */
        public function unlink(string $path): bool {
            $context = $this->context;
            return self::native(static fn() => $context ? unlink($path, $context) : unlink($path));
        }

        /**
         * Rename.
         *
         * @param string $from
         * @param string $to
         * @return bool
         */
        public function rename(string $from, string $to): bool {
            $context = $this->context;
            return self::native(static fn() => $context ? rename($from, $to, $context) : rename($from, $to));
        }

        /**
         * Make a directory.
         *
         * @param string $path
         * @param int $mode
         * @param int $options
         * @return bool
         */
        public function mkdir(string $path, int $mode, int $options): bool {
            $recursive = (bool) ($options & STREAM_MKDIR_RECURSIVE);
            $context = $this->context;
            return self::native(static fn() => $context ? mkdir($path, $mode, $recursive, $context)
                : mkdir($path, $mode, $recursive));
        }

        /**
         * Remove a directory.
         *
         * @param string $path
         * @param int $options
         * @return bool
         */
        public function rmdir(string $path, int $options): bool {
            $context = $this->context;
            return self::native(static fn() => $context ? rmdir($path, $context) : rmdir($path));
        }

        /**
         * Open a directory.
         *
         * @param string $path
         * @param int $options
         * @return bool
         */
        public function dir_opendir(string $path, int $options): bool {
            $context = $this->context;
            $this->handle = self::native(static fn() => $context ? opendir($path, $context) : opendir($path));
            return $this->handle !== false;
        }

        /**
         * Read a directory entry.
         *
         * @return string|false
         */
        public function dir_readdir() {
            return self::native(fn() => readdir($this->handle));
        }

        /**
         * Rewind a directory.
         *
         * @return bool
         */
        public function dir_rewinddir(): bool {
            self::native(fn() => rewinddir($this->handle));
            return true;
        }

        /**
         * Close a directory.
         *
         * @return bool
         */
        public function dir_closedir(): bool {
            self::native(fn() => closedir($this->handle));
            return true;
        }
    }

    mod_elang_branch_include::install();
}
