<?php
/**
 * Checks what remains after a deletion. Run after compat.php, with `wp eval-file tests/uninstall.php kept|removed`:
 * "kept" after deleting a duplicate copy, "removed" after deleting the only copy.
 */
defined('ABSPATH') || exit(1);
$kept = ($args[0] ?? '') === 'kept';
$ok = is_array(get_option('c2b_ric_settings')) === $kept;
echo ($ok ? '  ok     ' : '  FAIL   ') . 'settings ' . ($kept ? 'kept' : 'removed') . "\n";
if (!$ok) exit(1);
