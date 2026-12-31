# Staging checklist

Checks to run on a copy of the site before using the plugin in production, and again after a major Divi update.

The expected values below use a 1500 × 1000 image. Yours depend on the sizes registered on the site.

## 1. Reference

- [ ] Note the `<img>` attributes of an Image module without any `c2b-img-` class.
- [ ] Activate the plugin, purge the cache and compare: the markup must be identical.

## 2. Image in a list or loop

Classes: `c2b-img-max-980 c2b-img-auto c2b-img-lazy`

- [ ] With **Simulation** on, the diagnostic shows "Simulated" and the page is unchanged.
- [ ] With **Simulation** off, `src` is the 980 × 653 file and `srcset` contains nothing wider than 980 px.
- [ ] `sizes` is `auto, (max-width: 980px) 100vw, 980px` and `loading` is `lazy`.
- [ ] In a loop, several items with different images are all correct.

## 3. Main image

Classes: `c2b-img-max-1280 c2b-img-lcp`

- [ ] `src` is the 1280 × 853 file.
- [ ] `loading` is `eager` and `fetchpriority` is `high`.
- [ ] Only one image per page uses `c2b-img-lcp`.

## 4. Fallbacks and exclusions

- [ ] Adding `c2b-img-ignore` restores Divi's markup.
- [ ] So does an unknown class, or a cap below the smallest available file.
- [ ] A content ID and a post type entered in the settings are excluded.

## 5. WooCommerce and multilingual sites, if applicable

- [ ] Product galleries, thumbnails and lightboxes work as before.
- [ ] Each language shows the right image. Excluding one translation does not affect the others.

## 6. Browsers and network

- [ ] In Chrome, Firefox and Safari, with the browser cache disabled, the network panel shows the expected files on mobile and desktop.
- [ ] Images remain sharp on a high-density screen, and cropping is unchanged.
- [ ] Images keep their displayed width. An image narrower than before means that the cap is too low for its column.
- [ ] Transferred bytes, LCP and CLS are compared before and after.

## 7. Production

- [ ] Purge the page cache and the CDN.
- [ ] Check the page again while signed out, with every optimization tool enabled.

To go back, remove the classes or deactivate the plugin, then purge the caches.
