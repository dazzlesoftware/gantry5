# Installing built Genesis packages on Grav

## Requirements

- Grav 1.7 (1.7.48 or newer) with the Admin plugin, or Grav 2 with Admin2 (and the API plugin it uses)
- PHP 8.3 or newer
- A current backup of the site

## Grav 2 and Admin2

Genesis themes render on Grav 2 exactly as on Grav 1.7. The administration differs:

- Admin2 is an application that talks to Grav's API plugin; it cannot show the Genesis administration inside
  its own screens. Genesis therefore serves its administration itself, at **`<admin route>/genesis`**
  (`/admin/genesis` by default, the same address as with the classic Admin on Grav 1.7).
- Admin2 shows **Genesis** in its sidebar (for users who may use it). That page opens the Genesis
  administration: it asks the API for a single-use ticket valid for 60 seconds and hands the signed-in Admin2
  user over to the Genesis administration, which then keeps its own session (30 minutes without activity by
  default; `admin2.session_timeout` in `user/config/plugins/genesis.yaml`, in seconds). It does not sign the
  user in to the site. **Back to the administration** returns to Admin2, **Close Genesis** ends the Genesis
  session.
- Opening an address of the Genesis administration without a Genesis session leads to Admin2's Genesis page,
  which hands the user over and returns to the requested address. When Admin2 must ask for the sign-in first,
  the Genesis administration opens on its start page instead.
- Permissions are those of Grav 1.7 plus their Admin2 equivalents: signing in to the administration
  (`admin.login`, or Admin2's `api.login` / `api.access`, or a super user) **and** `admin.genesis`,
  `admin.themes`, `admin.super` or Admin2's `api.super`. **Platform Settings** (Genesis plugin settings) also
  needs `admin.plugins` or Admin2's `api.config.write` (or `api.super`).
- A user signed in to the site (Login plugin) with these permissions can also open `/admin/genesis`.
- The account is checked again on every request: disabling or deleting it, or changing its password, ends
  the Genesis session.

On Grav 2 the package manager reads `compatibility` from the plugin's `blueprints.yaml` (Grav 1.7 and 2.0) and
replaces the `admin` dependency with Admin2.

## Install the Genesis plugin

1. Extract `grav-pkg_genesis_v<version>.zip` locally.
2. Copy its `genesis` directory to `<grav-root>/user/plugins/genesis`.
3. Ensure the web server can read the copied files.
4. Clear Grav's cache with `bin/grav clear-cache`, or use **Tools > Clear Cache** in Grav Admin.
5. In Grav Admin, open **Plugins > Genesis Framework** and confirm that the plugin is enabled.

When updating, replace the existing `user/plugins/genesis` directory with the newly built one while preserving site configuration stored elsewhere under `user/config`.

## Install a Genesis theme

1. Extract `grav-tpl_genesis_<theme>_v<version>.zip`.
2. Copy the extracted `genesis_<theme>` directory to `<grav-root>/user/themes/`.
3. Set `pages.theme` in `user/config/system.yaml` to `genesis_<theme>`, or select the theme in Grav Admin.
4. Clear Grav's cache.

Do not install the theme before the Genesis plugin; the theme depends on the framework.
