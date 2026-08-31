# Releasing a new version

Sites running this plugin check the **latest GitHub release** and offer
the update on their own Plugins screen. A release is therefore the only
thing that ships anything — a push to `master` on its own changes
nothing for any live site.

## Steps

1. **Bump the version in two places** in `epa-booking-engine.php`.
   They must match, and WordPress reads the header one:

   ```php
    * Version: 1.7.0
   define( 'EPA_BOOKING_ENGINE_VERSION', '1.7.0' );
   ```

2. **Commit and push.**

3. **Build the ZIP.** The folder inside it must be named
   `epa-booking-engine` — if it is not, installing the update renames
   the plugin directory and WordPress loses the plugin.

4. **Create the release, attaching the ZIP:**

   ```bash
   gh release create v1.7.0 epa-booking-engine-1.7.0.zip \
     --target master --title "1.7.0" --notes-file notes.md
   ```

## Two things that break this quietly

**The release must carry a ZIP asset.** Without one the update checker
falls back to GitHub's generated source archive, whose top folder is
named after the tag. That archive installs as a *different* plugin
directory, so the site ends up with two copies and the active one stops
receiving updates.

**The tag must be higher than the installed version**, compared the way
PHP's `version_compare` does it. `1.10.0` is newer than `1.9.0`;
`1.6.0-beta` is *older* than `1.6.0`.

## Checking it worked

On a site running the plugin: **Dashboard → Updates → Check again.**
The new version should be offered within a minute. WordPress caches the
result for about 12 hours, so without forcing a check the update can
appear to be missing when it is only cached.
