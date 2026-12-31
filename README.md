# Create2be – Divi Responsive Image Control

**[⬇ Download the plugin (ZIP)](https://github.com/Create2be/create2be-divi-responsive-image-control/releases/latest/download/create2be-divi-responsive-image-control.zip)** — do not use the green **Code** button, which does not provide an installable version.

Lets you choose which image file sizes Divi 5 sends to visitors, one Image module at a time, with a CSS class.

**Version** 1.1.2 · **WordPress** 6.7 or later · **PHP** 8.2 or later · **Divi** 5

## Background

By default, a Divi Image module offers the browser every responsive size it knows, up to the original file. On a wide screen, an image displayed at 400 px in a card can therefore load a 1500 px file.

With this plugin, a class on the module sets the limit. The files come from the sizes WordPress has already generated: nothing is resized, and the Media Library is never modified. Modules without a class are left exactly as Divi renders them.

For example, with `c2b-img-max-980 c2b-img-auto c2b-img-lazy`:

| Attribute | Divi alone | With the plugin |
|---|---|---|
| `src` | 1500 px file | 980 px file |
| `srcset` | 480, 980, 1280, 1500 px | 300, 480, 768, 980 px |
| `sizes` | Based on screen width | `auto, (max-width: 980px) 100vw, 980px` |
| `loading` | Decided by WordPress | `lazy` |

## Installation

1. Download the ZIP with the link above.
2. In WordPress, go to **Plugins → Add Plugin → Upload Plugin**.
3. Select the ZIP, install it, then activate the plugin.

Do not use GitHub's **Code → Download ZIP** button: the folder it contains has a different name, and WordPress would install it as a separate plugin.

## Updates

From version 1.1.0, new versions appear in **Dashboard → Updates** like any other plugin, and in tools that rely on WordPress update data, such as MainWP. The plugin must be active.

To go from 1.0.0 to 1.1.0, upload the new ZIP over the previous version. With MainWP, use **Install Plugins → Upload .zip file** and select **Overwrite existing version**.

The site reads a small file attached to the latest GitHub release, when WordPress checks for updates. The plugin sends neither the site address nor any other information about the site; as with any request, GitHub sees the server's IP address. A new version can take up to 12 hours to appear: use **Check again** on the Updates page to see it sooner.

To stop these checks, for example on a fork, remove the `Update URI` header.

## Getting started

1. In **Settings → Create2be Image Control**, enable **Simulation** and save.
2. In Divi, open an Image module and add the classes to its CSS Class field, separated by spaces and without a dot. Save the page.
3. Back in the plugin settings, enter the page's public URL under **Diagnostic**. The report at the bottom of the page lists the planned changes.
4. If they are correct, turn **Simulation** off and purge the page cache.

Common combinations:

| Use | Classes |
|---|---|
| Card in a list or loop | `c2b-img-max-980 c2b-img-auto c2b-img-lazy` |
| Main image at the top of a page | `c2b-img-max-1280 c2b-img-lcp` |
| Small square image | `c2b-img-thumbnail` |

Choose a cap of about twice the width at which the image is displayed, so that it stays sharp on high-density screens.

## Classes

| Class | Effect |
|---|---|
| `c2b-img-max-980` | Uses the largest file of the same proportions up to 980 px wide. Any width can be used. |
| `c2b-img-thumbnail`, `-medium`, `-medium-large`, `-large`, `-full` | Uses this WordPress size, and offers smaller files of the same proportions. |
| `c2b-img-woo-thumbnail` | Uses the WooCommerce thumbnail. `c2b-img-woocommerce-thumbnail` also works. |
| `c2b-img-` + name of a registered size | Uses a custom size. For `event_card`, write `c2b-img-event-card` or `c2b-img-event_card`. |
| `c2b-img-auto` | Lets supporting browsers choose the file from the displayed width. Only applies to lazy-loaded images. |
| `c2b-img-lazy` | Loads the image when it approaches the visible area. |
| `c2b-img-lcp` | Loads the image immediately, with high priority. Reserve it for the main image of the page. |
| `c2b-img-ignore` | Leaves the module untouched, whatever its other classes. |

When several classes are combined:

- `c2b-img-ignore` and exclusions always win;
- the smallest cap applies;
- with a cap and a named size, the size sets the proportions and the cap can reduce the width;
- `c2b-img-lcp` wins over `c2b-img-lazy`.

If a class is unknown, if two different sizes are requested, or if no suitable file exists, the module keeps its original markup, loading classes included. The diagnostic gives the reason.

The plugin does not stretch images. If the chosen file is narrower than the space available, the image is displayed at the width of the file: with `c2b-img-medium`, an image that used to fill an 820 px column becomes 300 px wide. Choose a cap larger than the displayed width, or set the image width in Divi.

## Settings

- **Simulation**: calculates the changes without applying them.
- **Exclusions**: by content ID or post type (`product`, `page`, etc.). On multilingual sites, list the ID of each translation.
- **Diagnostic**: report shown at the bottom of a public page, to signed-in administrators only. It covers the first 100 modules with a class and is not stored. The theme must call `wp_footer()`.
- **Import and export**: transfers the simulation and exclusion settings as JSON. Check the content IDs after importing on another site.

The settings page is available in English and French.

## Limitations

- Only Divi 5's native Image module is supported. Galleries, backgrounds, legacy (Divi 4) modules and images inside other modules are ignored.
- Files must exist in the attachment's WordPress metadata. After adding an image size, regenerate the thumbnails.
- SVG and GIF files are not resized. Loading classes still apply to them.
- Images already handled by another lazy-loading tool (`data-src`, etc.) or placed in a `<picture>` element are left untouched.
- The Visual Builder, previews, feeds and content loaded through the REST API keep Divi's markup.
- An optimization plugin or CDN may change the images after this plugin. Check the final page.

Before using the plugin on a live site, follow the [staging checklist](docs/staging-checklist.md).

## Deactivation and removal

Deactivating the plugin restores Divi's markup: purge the page cache afterwards. The classes left on the modules have no effect.

Deleting the plugin removes its settings, on every site of a multisite network. If another copy of the plugin is installed, they are kept. Updating or deactivating the plugin keeps them.

## Changelog

- **1.1.2**: the plugin title now mentions Divi, like the repository. The installation folder is unchanged.
- **1.1.1**: settings are removed when the plugin is deleted.
- **1.1.0**: new versions are offered in WordPress and MainWP.
- **1.0.0**: first public version.

## Automated tests

[GitHub Actions](https://github.com/Create2be/create2be-divi-responsive-image-control/actions) tests the plugin every week, and on every code change, with WordPress 6.7, the current version and the upcoming one. The tests use real image files and the markup produced by Divi 5.21.0. Divi is a commercial product and is not installed for these tests. Version 1.0.0 was also checked on a site running Divi 5.21.0 and WordPress 7.2. Try the plugin on a staging site first, and again after every major Divi update.

To run them on a disposable site: `wp eval-file tests/compat.php`. `php tests/run.php /path/to/wordpress` runs 45 further checks without a database.

## Publishing a new version

1. Change `Version` in `create2be-responsive-image-control.php`, and `Tested up to`, `Requires at least` or `Requires PHP` if needed. Update this README.
2. Push to `main` and wait for the tests to pass.
3. Publish a GitHub release whose tag is the bare version number, such as `1.2.0`. Do not mark it as a pre-release.

The release workflow then attaches the ZIP and `update.json`, which announces the version to the sites. Every site with the plugin will be offered this version: test it on a staging site first.

If a release is faulty, publish a corrected version with a higher number. Deleting the release stops new updates, but does not restore the previous version on updated sites.

## License

[GPL v2 or later](LICENSE). Provided without warranty.

Developed by [Create2be](https://create2.be). Independent project, not affiliated with Elegant Themes or WooCommerce.
