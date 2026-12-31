<?php
/**
 * Compatibility tests, run with `wp eval-file tests/compat.php`.
 * Run on a disposable site only: an image and settings are created.
 *
 * The module markup is the one produced by Divi 5.21.0. Divi itself is not installed.
 */
defined('ABSPATH') || exit(1);

use Create2be\ResponsiveImageControl as Ric;

$failures = 0;
$check = static function ($label, $ok, $detail = null) use (&$failures) {
    echo ($ok ? '  ok     ' : '  FAIL   ') . $label . "\n";
    if (!$ok) {
        $failures++;
        if ($detail !== null) echo '           got: ' . wp_json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
};
$guard = static function ($title, callable $test) use ($check) {
    echo "\n$title\n";
    try {
        $test();
    } catch (\Throwable $e) {
        $check('runs without error', false, get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    }
};

echo 'WordPress ' . get_bloginfo('version') . ' · PHP ' . PHP_VERSION . "\n";
require_once ABSPATH . 'wp-admin/includes/admin.php';
delete_option(Ric\OPTION);

// A real 1500 × 1000 image, resized by WordPress to the sizes Divi registers.
add_image_size('et-pb-image--responsive--desktop', 1280, 720 * 2);
add_image_size('et-pb-image--responsive--tablet', 980, 551 * 2);
add_image_size('et-pb-image--responsive--phone', 480, 270 * 2);
add_image_size('et-pb-portfolio-image', 400, 284, true);
$source = wp_tempnam('c2b.jpg') . '.jpg';
imagejpeg(imagecreatetruecolor(1500, 1000), $source);
$image = media_handle_sideload(['name' => 'c2b-sample.jpg', 'tmp_name' => $source], 0);
if (is_wp_error($image)) {
    echo $image->get_error_message() . "\n";
    exit(1);
}
$full = wp_get_attachment_url($image);
$base = dirname($full) . '/' . wp_basename($full, '.jpg');

// Attributes and their order as rendered by Divi 5.21.0.
$module = static fn($classes = '', $extra = '') => '<div class="' . trim("et_pb_image_0 et_pb_image et_pb_module et_flex_module $classes") . '"><span class="et_pb_image_wrap">'
    . "<img src=\"$full\" alt=\"Sample\" width=\"1500\" height=\"1000\" srcset=\"$full 1500w, $base-1280x853.jpg 1280w, $base-980x653.jpg 980w, $base-480x320.jpg 480w\""
    . ' sizes="(min-width: 0px) and (max-width: 480px) 480px, (min-width: 481px) and (max-width: 980px) 980px, (min-width: 981px) and (max-width: 1280px) 1280px, (min-width: 1281px) 1500px, 100vw"'
    . " class=\"wp-image-$image\"$extra /></span></div>";
$render = static fn($html, $name = 'divi/image') => apply_filters('divi_module_wrapper_render', $html, ['name' => $name]);
$read = static function ($html) use ($base) {
    $tag = new WP_HTML_Tag_Processor($html);
    $tag->next_tag('IMG');
    $values = [];
    foreach (['src', 'width', 'height', 'srcset', 'sizes', 'loading', 'fetchpriority', 'decoding'] as $name) {
        $value = $tag->get_attribute($name);
        if ($value !== null) $values[$name] = str_replace($base, '~', $value);
    }
    return $values;
};

$guard('Plugin', static function () use ($check) {
    $check('plugin is active', is_plugin_active('create2be-responsive-image-control/create2be-responsive-image-control.php'));
    $check('hooked on the Divi module output', has_filter('divi_module_wrapper_render') !== false);
});

$guard('Divi 5 Image module', static function () use ($check, $module, $render, $read) {
    $check('no class: markup unchanged', $render($module()) === $module());

    $got = $read($render($module('c2b-img-max-980 c2b-img-auto c2b-img-lazy')));
    $want = ['src' => '~-980x653.jpg', 'width' => '980', 'height' => '653', 'srcset' => '~-300x200.jpg 300w, ~-480x320.jpg 480w, ~-768x512.jpg 768w, ~-980x653.jpg 980w',
        'sizes' => 'auto, (max-width: 980px) 100vw, 980px', 'loading' => 'lazy', 'decoding' => 'async'];
    $check('980 px cap, lazy, auto sizes', $got == $want, $got);

    $got = $read($render($module('c2b-img-max-1280 c2b-img-lcp')));
    $check('1280 px cap, high priority', $got['src'] === '~-1280x853.jpg' && $got['loading'] === 'eager' && $got['fetchpriority'] === 'high' && !str_contains($got['srcset'], '1500w'), $got);

    $got = $read($render($module('c2b-img-medium')));
    $check('WordPress size', $got['src'] === '~-300x200.jpg' && $got['srcset'] === '~-300x200.jpg 300w', $got);

    $got = $read($render($module('c2b-img-et-pb-portfolio-image')));
    $check('registered custom size with its own ratio', $got['src'] === '~-400x284.jpg' && $got['srcset'] === '~-400x284.jpg 400w', $got);

    foreach (['c2b-img-max-980 c2b-img-ignore' => 'ignored module', 'c2b-img-unknown c2b-img-lazy' => 'unknown class', 'c2b-img-max-100' => 'cap below every file'] as $classes => $label) {
        $check("$label: markup unchanged", $render($module($classes)) === $module($classes));
    }
    $check('other modules unchanged', $render($module('c2b-img-medium'), 'divi/blurb') === $module('c2b-img-medium'));
    $deferred = $module('c2b-img-medium', ' data-src="x"');
    $check('image handled by another lazy loader unchanged', $render($deferred) === $deferred);
});

$guard('WordPress image processing after the plugin', static function () use ($check, $module, $render, $read) {
    $got = $read(wp_filter_content_tags($render($module('c2b-img-max-980 c2b-img-auto c2b-img-lazy'))));
    $check('cap and lazy loading kept', !str_contains($got['srcset'], '1500w') && !str_contains($got['srcset'], '1280w') && $got['loading'] === 'lazy' && str_starts_with($got['sizes'], 'auto, ') && !str_starts_with($got['sizes'], 'auto, auto'), $got);
    $got = $read(wp_filter_content_tags($render($module('c2b-img-max-1280 c2b-img-lcp'))));
    $check('high priority kept', $got['loading'] === 'eager' && $got['fetchpriority'] === 'high', $got);
});

$guard('Settings', static function () use ($check, $module, $render) {
    $tagged = $module('c2b-img-medium');
    update_option(Ric\OPTION, ['simulation' => true, 'ids' => [], 'types' => []]);
    $check('simulation keeps the markup', $render($tagged) === $tagged);

    $post = wp_insert_post(['post_title' => 'Sample', 'post_status' => 'publish']);
    $GLOBALS['post'] = get_post($post);
    update_option(Ric\OPTION, ['simulation' => false, 'ids' => [], 'types' => []]);
    $check('changes applied once simulation is off', $render($tagged) !== $tagged);
    update_option(Ric\OPTION, ['simulation' => false, 'ids' => [$post], 'types' => []]);
    $check('excluded content ID', $render($tagged) === $tagged);
    update_option(Ric\OPTION, ['simulation' => false, 'ids' => [], 'types' => ['post']]);
    $check('excluded post type', $render($tagged) === $tagged);
    update_option(Ric\OPTION, ['simulation' => false, 'ids' => [], 'types' => []]);
    unset($GLOBALS['post']);

    wp_set_current_user(get_users(['role' => 'administrator', 'number' => 1])[0]->ID);
    ob_start();
    Ric\settings_page();
    $page = ob_get_clean();
    $check('settings page rendered', str_contains($page, 'c2b_ric_settings[simulation]') && str_contains($page, 'c2b_ric_transfer'));

    $_GET['c2b_diagnostic'] = wp_create_nonce('c2b_ric_diagnostic');
    $render($tagged);
    ob_start();
    Ric\diagnostic_panel();
    $check('diagnostic shown to administrators', str_contains(ob_get_clean(), '-300x200.jpg'));
    wp_set_current_user(0);
    ob_start();
    Ric\diagnostic_panel();
    $check('diagnostic hidden from visitors', ob_get_clean() === '');
    unset($_GET['c2b_diagnostic']);
});

$guard('Translations', static function () use ($check) {
    foreach (['FR', 'BE', 'CA', 'CH', 'LU'] as $country) {
        unload_textdomain(Ric\DOMAIN);
        load_textdomain(Ric\DOMAIN, WP_PLUGIN_DIR . '/create2be-responsive-image-control/languages/' . Ric\DOMAIN . "-fr_$country.mo", get_locale());
        $check("fr_$country", __('Simulated', Ric\DOMAIN) === 'Simulé', __('Simulated', Ric\DOMAIN));
    }
});

$guard('Updates', static function () use ($check) {
    $file = 'create2be-responsive-image-control/create2be-responsive-image-control.php';
    $installed = get_plugin_data(WP_PLUGIN_DIR . "/$file", false, false);
    $check('Update URI header matches the repository', $installed['UpdateURI'] === Ric\REPOSITORY, $installed['UpdateURI']);

    // WordPress.org and GitHub are simulated.
    $reply = null;
    $asked = [];
    $mock = static function ($value, $request, $url) use (&$reply, &$asked) {
        $answer = static fn($code, $body) => ['headers' => [], 'body' => $body, 'response' => ['code' => $code, 'message' => ''], 'cookies' => [], 'filename' => null];
        if (str_contains($url, 'api.wordpress.org')) return $answer(200, '{"plugins":[],"translations":[],"no_update":[]}');
        if (!str_starts_with($url, Ric\REPOSITORY . '/')) return $answer(404, ''); // Other plugins.
        $asked[] = [$url, $request['user-agent']];
        return is_array($reply) ? $answer(200, wp_json_encode($reply)) : $answer(404, 'Not Found');
    };
    add_filter('pre_http_request', $mock, 10, 3);
    $updates = static function ($release) use (&$reply, $file) {
        $reply = $release;
        delete_site_transient('update_plugins');
        wp_update_plugins();
        $found = get_site_transient('update_plugins');
        return [$found->response[$file] ?? null, $found->no_update[$file] ?? null];
    };
    $release = ['version' => '99.1.0', 'requires' => '6.7', 'requires_php' => '8.2', 'tested' => '7.2'];

    [$new] = $updates($release);
    $check('new version offered', ($new->new_version ?? '') === '99.1.0', $new);
    $check('package taken from the repository', ($new->package ?? '') === Ric\REPOSITORY . '/releases/download/99.1.0/create2be-divi-responsive-image-control.zip', $new);
    $check('site address not disclosed', $asked === [[Ric\REPOSITORY . '/releases/latest/download/update.json', 'WordPress']], $asked);
    [$new, $same] = $updates(['version' => $installed['Version']] + $release);
    $check('current version: nothing offered', $new === null && $same !== null, [$new, $same]);
    $check('release not found: nothing offered', $updates(null)[0] === null);
    $check('invalid release file: nothing offered', $updates(['version' => '99/../x'] + $release)[0] === null && $updates(['version' => '99.1.0'])[0] === null);
    $check('other GitHub plugins unaffected', apply_filters('update_plugins_github.com', false, ['UpdateURI' => 'https://github.com/other/plugin'], 'other/other.php', []) === false);

    require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
    $reply = $release;
    $details = plugins_api('plugin_information', ['slug' => 'create2be-responsive-image-control']);
    $check('details window', !is_wp_error($details) && $details->version === '99.1.0', $details);
    remove_filter('pre_http_request', $mock);
    delete_site_transient('update_plugins');
});

wp_delete_attachment($image, true);
echo $failures ? "\n$failures failure(s).\n" : "\nAll tests passed.\n";
if ($failures) exit(1);
