# Troop Tracker — XenForo Addon

**Addon ID:** `ObsidianSlicers/TroopTracker`  
**Version:** 1.4.0  
**Developer:** [Obsidian Slicers](https://github.com/obsidianslicers)  
**Requires:** XenForo 2.2.0+

Custom XenForo addon for the Troop Tracking Xenforo integration. Exposes API endpoints for user groups, upgrade/donation stats, smilies, and mobile user actions (block, report).

---

## Table of Contents

1. [File Structure](#file-structure)
2. [Installation](#installation)
3. [Registering Routes](#registering-routes)
4. [API Key Setup](#api-key-setup)
5. [Endpoints Reference](#endpoints-reference)
6. [API Scopes](#api-scopes)
7. [Development — CLI Commands](#development--cli-commands)
8. [Automatic Deploy](#automatic-deploy)

---

## File Structure

```
ObsidianSlicers/TroopTracker/
│
├── addon.json                          Addon metadata (ID, version, author)
├── Setup.php                           Install / upgrade / uninstall hooks
│
├── Admin/Controller/
│   ├── Dashboard.php                   Admin > Troop Tracker dashboard
│   └── TrackerStyles.php               Appearance > Troop Tracker styles
│
├── Api/Controller/
│   ├── Smilies.php                     GET    /api/smilies/
│   ├── TrooperApi.php                  GET    /api/trooper-api/version
│   │                                   POST   /api/trooper-api/event-cache
│   │                                   POST   /api/trooper-api/trooper-style
│   │                                   POST   /api/trooper-api/thread-prefixes
│   │                                   GET    /api/trooper-api/block-user
│   │                                   GET    /api/trooper-api/report-post
│   │                                   POST   /api/trooper-api/watch-thread
│   │                                   DELETE /api/trooper-api/watch-thread
│   ├── UpgradeStats.php                GET    /api/upgrade-stats/
│   │                                   GET /api/upgrade-stats/user
│   └── UserGroups.php                  GET /api/user-groups/
│
├── Repository/
│   ├── UpgradeStats.php                DB queries for upgrade/donation data
│   └── UserGroups.php                  DB queries for user group membership
│
├── BbCode/EventBox.php                 [TROOPTRACKER=id] live event box
├── Cron/PruneTrackerCache.php          Clears old tracker answers hourly
├── Job/MatchMemberStyles.php           Moves linked members to their tracker theme's style
├── Listener/Holidays.php               Forum pages use a Galactic Holidays day's style
├── Option/TrackerUrl.php               Checks the Tracker URL option
├── Pub/Controller/Thread.php           Loads a thread page's trooper cards in one request
├── Service/
│   ├── EventBox.php                    Renders the event box
│   ├── Holidays.php                    Which Galactic Holidays day the forum shows, and its style
│   ├── OldTemplateEdits.php            Finds and removes the old hand-made TKID template edits
│   ├── Post/EditorService.php          Silent event post rewrites skip the edit history
│   ├── StyleBuilder.php                Builds one forum style per tracker theme and holiday
│   ├── StyleSync.php                   Keeps a member's forum style and tracker theme the same
│   ├── ThreadPrefixes.php              Makes the Open / Full / Cancelled / Completed prefixes
│   └── TrackerApi.php                  Reads the tracker's forum API, with a 5-minute cache
├── Template/
│   ├── Holidays.php                    A holiday's look, background, banner and footer buttons
│   └── TrooperCard.php                 TKID, name and troops on posts, profiles and tooltips
├── Widget/
│   ├── EventBox.php                    Event box in the thread sidebar
│   └── UpcomingTroops.php              Next open troops
│
└── _data/
    ├── routes.xml                      The 4 API routes and 2 admin routes
    ├── api_scopes.xml                  upgrades:read, usergroups:read, smilie:read
    ├── options.xml                     Settings under Setup > Options > Troop Tracker
    ├── templates.xml                   Admin pages, event box, widgets, trooper cards, holidays
    ├── template_modifications.xml      TKIDs and trooper cards; holiday parts of PAGE_CONTAINER
    ├── code_event_listeners.xml        Style sync; a holiday's style on forum pages
    ├── phrases.xml                     Every label and message the add-on shows
    └── ...                             Other XenForo exports (cron, widgets, navigation, ...)
```

---

## Installation

### Option A — Admin Panel (recommended for production)

1. Download the zip (e.g. `ObsidianSlicers-TroopTracker-1.4.0.zip`) from the newest release on the [Releases page](https://github.com/obsidianslicers/troop-tracker-xenforo-addons/releases). Use that zip, not GitHub's "Source code" download: XenForo rejects a plain zip of the repository as "not a valid add-on", because it needs the files under `upload/src/addons/ObsidianSlicers/TroopTracker/` with a `hashes.json`.
2. Log in to **XenForo Admin Panel**.
3. Go to **Admin > Add-ons > Install/Upgrade from archive**.
4. Upload the zip and click **Install** or **Upgrade**.
5. Proceed to [Registering Routes](#registering-routes).

### Upgrading from 1.2.0 or earlier

1.2.1 no longer changes how XenForo checks attachment or user permissions; stock XenForo rules apply. After upgrading:

1. Delete the leftover `src/addons/ObsidianSlicers/TroopTracker/XF/` folder on the server. XenForo does not remove files dropped from an add-on.
2. If the older `TroopTrackerViewAttachment` add-on is installed, uninstall it. Troop Tracker loads forum attachments through the API key, so it is no longer needed.

### Dashboard (1.3.0)

**Admin > Troop Tracker** (its own section in the admin sidebar) is the add-on's dashboard: every setting, a **Test connection** button, which features and widgets are on, the Troop Tracker styles, any old TKID template edits, and the tracker cache with a button to clear it. The same settings are also under Setup > Options > Troop Tracker.

### Troop Tracker styles (1.3.0)

**Admin > Troop Tracker > Troop Tracker styles** (also under Appearance) reads the tracker's themes, with their colours, and **Build forum styles** makes one forum style for each (Troop Tracker: Stormtrooper, Clone, ...), or updates them in place. Build again after the tracker's colours change. From 1.3.3, upgrading the add-on builds them again too, so colour fixes in a new version (such as 1.3.3's readable phone menu and New posts button) reach the forum without a click; if the tracker can't be reached during the upgrade, the styles stay as they were, the error log says so, and **Build forum styles** finishes the job. Tick **Make the tracker's default theme the forum's default style** to keep the forum default in step; an hourly check follows it.

**Match members' forum styles to their tracker themes** (ticked by default, 1.3.1) runs after the build as a background job. It moves every member linked to the tracker (with a `trackerid`) to the Troop Tracker style of their tracker theme, using the tracker's `forum-api/trooper-themes`. The tracker wins, and nothing is sent back to it. That includes troopers on the tracker's default theme, so members who never picked a theme move to its style (Troop Tracker: Stormtrooper). The page shows how many members the last run moved, how many already matched, and how many weren't found on the tracker. Building again only changes members who have drifted. It needs a tracker with obsidianslicers/trooper-tracker#816.

A trooper's own choice follows them between the sites: picking a theme on the tracker moves their forum account to the matching Troop Tracker style, and picking one of those styles in the forum's style chooser sets their tracker theme. Other forum styles leave the tracker alone. This needs the Tracker read key, the forum account linked on the tracker, and the styles built.

### Tracker tab (1.3.0)

The add-on can put a **Tracker** tab in the forum's navigation. Members who click it land on Troop Tracker signed in with their forum account (XenForo may ask them to approve Troop Tracker first). It needs Troop Tracker's XenForo plugin 1.2.0 or newer.

1. Go to **Admin > Troop Tracker**.
2. Set **Tracker URL** to your tracker's address, for example `https://tracker.example.com`.
3. **Show Tracker tab** is on from 1.3.1, so the tab appears once the URL is set.

The tab stays hidden until the URL is set. Rename or move it under **Setup > Public navigation**.

### Live troops on the forum (1.3.0)

With a read key, the forum can show live tracker data. It needs Troop Tracker's XenForo plugin 1.2.0 or newer.

1. On Troop Tracker, open **Command Staff > Plugins**, open the XenForo plugin's settings and set a long random **Forum read key**.
2. On the forum, go to **Admin > Troop Tracker**, set **Tracker URL**, and paste the same key into **Tracker read key**.

The Tracker tab, TKIDs and trooper cards are on from 1.3.1, and the event box and upcoming troops widgets are placed (installing or upgrading does this once; a forum that already has a widget doesn't get a second, and a widget you remove stays removed). They show nothing until the Tracker URL, and for cards and widgets the key, is set. TKIDs stay off while a style still has the old hand-made TKID edits; removing those on **Appearance > Troop Tracker styles** switches them on. Each can be turned off under **Admin > Troop Tracker**; **Show Troop Tracker widgets** hides both widgets at once, and turning it back on brings them back where they were.

What the forum can show:

- **Event box in a post:** `[TROOPTRACKER=123][/TROOPTRACKER]` shows event 123's status, each shift with spots left and its roster, a **Sign up** button, and the event's details (location, website, attendees, parking, blasters, amenities, organizer comments). A member already going sees "You're going". The details show only to members who can read the event's own forum thread, so the tag in another forum shows none. Threads the tracker makes with this box keep only the event's name, address and a tracker link as text, for forum search, alert emails and quotes.
- **Event box widget:** add the **Troop Tracker: event box** widget to the *Thread view: Sidebar* position under **Appearance > Widgets**. It shows the box on any thread a tracker event is linked to, and nothing on other threads.
- **Upcoming troops widget:** add **Troop Tracker: upcoming troops** anywhere (the forum list sidebar works well) and pick how many troops to show.
- **TKIDs** (**Show TKIDs on posts, profiles and tooltips**): each member's TKID and name, linked to their service record, then show under their name on posts, on their profile and in their member tooltip. It uses the `trackerid`, `tkid` and `fullname` custom fields that the tracker's user sync fills in, and needs only the Tracker URL. This replaces the template edits the old setup steps had you make by hand. If your styles still have them, **Appearance > Troop Tracker styles** lists them and can remove just those blocks.
- **Trooper cards** (**Show trooper cards on posts**): adds each member's troop count to their card on posts and their profile. This needs the read key. Minors, troopers who aren't active, and troopers who turned their card off on the tracker never get a count.

Every link opens the tracker through `/go`, so members arrive signed in. Answers from the tracker are kept for 5 minutes in the `xf_tt_tracker_cache` table (30 minutes for a thread with no event), so a busy thread costs the tracker one request, and a slow tracker holds a page up for at most 3 seconds. When a sign-up, cancellation, status change or edit is saved, the tracker clears that one event (`POST api/trooper-api/event-cache`), so the box shows it on the next page view; if that call fails, the 5 minutes still apply. While the tracker can't be reached, the box shows the last answer it got, with a warning. An hourly cron entry removes answers that expired over a week ago.

### Galactic Holidays (1.4.0)

When Troop Tracker's **Galactic Holidays** plugin (1.1.0 or newer) takes over the tracker for a day (April Fools' Day, 501st Day, May the Fourth, Revenge of the Fifth, the 50th anniversary, Life Day), the forum follows, so the two still look like one site:

- **Colours:** the forum switches to that day's style, **Troop Tracker holiday: May the Fourth** and so on. These are hidden styles (members can't pick them) built like the Troop Tracker styles, from colours the tracker sends. They are built by themselves: on upgrade, on **Build forum styles**, and by the hourly cron entry when the tracker's colours change. The 50th anniversary keeps each member's own style.
- **Background and entrance:** the same moving background and once-a-day entrance as the tracker, drawn by the tracker's own script (loaded from the tracker), with **Skip**, and Revenge of the Fifth's banner at the top of the page.
- **Way out:** the footer has **Replay the entrance**, **Pause the background** and **Use my own theme**, which puts the member's own style back until midnight (a `xf_tt_holiday_off` cookie; **Turn it back on** undoes it). With "reduce motion" on, there is no entrance and the background stands still.
- **Left out:** April Fools' swapped words and joke away missions stay on the tracker, so nobody's posts or real event threads change.

The tracker decides everything else: which days are switched on, their dates, and previews (**Command Staff > Plugins > Galactic Holidays**). A day a System Owner previews there shows to forum administrators. Days start and end at midnight in the tracker's time zone; the forum asks the tracker at most every 5 minutes, so a day can start or end up to 5 minutes late. It needs only the **Tracker URL**. Turn it off for the forum with **Galactic Holidays** under **Admin > Troop Tracker**. A forum whose tracker doesn't have the plugin switched on sees no change.

### Option B — CLI (recommended for development)

From your XenForo root:

```bash
# Import all addon data (routes, scopes, extensions, phrases)
php cmd.php xf-dev:import --addon "ObsidianSlicers/TroopTracker"

# Rebuild caches
php cmd.php xf:rebuild-caches
```

After running these commands the addon is fully active — no admin panel steps required.

---

## Registering Routes

Routes must be registered in the XenForo database. If you used the CLI import above they are already registered. If you need to add or re-add them manually:

**Admin > Development > Routes > Add Route**

> Note: The **Development** menu is only visible when XenForo development mode is enabled (`config.php`: `$config['development']['enabled'] = true;`). If development mode is off, routes imported via CLI are still active — you just can't edit them in the panel.

Fill in **only** these fields for each route. Leave all others blank.

---

### Route 1 — Trooper API

| Field | Value |
|---|---|
| Route type | `API` |
| Route prefix | `trooper-api` |
| Controller | `ObsidianSlicers\TroopTracker\Api\Controller\TrooperApi` |
| Add-on | `ObsidianSlicers/TroopTracker` |

---

### Route 2 — User Groups

| Field | Value |
|---|---|
| Route type | `API` |
| Route prefix | `user-groups` |
| Controller | `ObsidianSlicers\TroopTracker\Api\Controller\UserGroups` |
| Add-on | `ObsidianSlicers/TroopTracker` |

---

### Route 3 — Upgrade Stats

| Field | Value |
|---|---|
| Route type | `API` |
| Route prefix | `upgrade-stats` |
| Controller | `ObsidianSlicers\TroopTracker\Api\Controller\UpgradeStats` |
| Add-on | `ObsidianSlicers/TroopTracker` |

---

### Route 4 — Smilies

| Field | Value |
|---|---|
| Route type | `API` |
| Route prefix | `smilies` |
| Controller | `ObsidianSlicers\TroopTracker\Api\Controller\Smilies` |
| Add-on | `ObsidianSlicers/TroopTracker` |

---

## API Key Setup

All endpoints require an API key passed in the request header.

1. Go to **Admin > Tools > API keys > Add API key**.
2. Set a **Key description** (e.g. "Troop Tracker Mobile App").
3. Under **Scopes**, enable:
   - `upgrades:read` — for upgrade stats endpoints
   - `usergroups:read` — for user groups endpoint
   - `smilie:read` — for smilies endpoint
4. Save and copy the generated key.

Pass the key on every request:

```
XF-Api-Key: YOUR_API_KEY
```

For endpoints that act on behalf of a logged-in user (block-user, report-post), also pass:

```
XF-Api-User: USER_ID
```

---

## Endpoints Reference

> **Base URL:** `http://your-forum.com/index.php?api/`  
> Local dev example: `http://localhost:8888/forum/index.php?api/`

---

### GET `api/smilies`

Returns all smilies and smilie categories for the forum.

**Required scope:** `smilie:read`  
**Auth required:** API key only

**Example:**
```
http://localhost:8888/forum/index.php?api/smilies
```

**Response:**
```json
{
  "categories": [
    {
      "smilie_category_id": 1,
      "title": "General",
      "display_order": 10
    }
  ],
  "smilies": [
    {
      "smilie_id": 1,
      "title": "Smile",
      "smilie_text": [":)"],
      "smilie_category_id": 1,
      "display_order": 10,
      "display_in_editor": true,
      "emoji_shortname": ":smile:",
      "image_url": "styles/default/xenforo/smilies/smile.png",
      "image_url_2x": "",
      "sprite_mode": false,
      "sprite_params": null
    }
  ],
  "base_url": "https://your-forum.com/",
  "total": 42
}
```

---

### GET `api/user-groups`

Returns all user groups (primary and secondary) that a given user belongs to. When `user_id` is omitted, returns every user group on the forum (since 1.2.0).

**Required scope:** `usergroups:read`  
**Auth required:** API key only

**Parameters:**

| Param | Type | Required | Description |
|---|---|---|---|
| `user_id` | integer | No | XenForo user ID. Omit to list every user group. |

**Example:**
```
http://localhost:8888/forum/index.php?api/user-groups&user_id=1
```

**Response:**
```json
{
  "userId": 1,
  "userGroups": [
    {
      "groupID": 3,
      "title": "501st Member",
      "bannerText": "Stormtrooper",
      "order": 1000,
      "isPrimary": true
    },
    {
      "groupID": 7,
      "title": "Garrison Staff",
      "bannerText": "Staff",
      "order": 900,
      "isPrimary": false
    }
  ]
}
```

**Response (no `user_id`):**
```json
{
  "userGroups": [
    { "groupID": 3, "title": "501st Member", "bannerText": "Stormtrooper" },
    { "groupID": 7, "title": "Garrison Staff", "bannerText": "<img src=\"data/assets/staff.png\" />" }
  ]
}
```

**Error responses:**

| Status | Reason |
|---|---|
| 404 | User not found |

---

### GET `api/upgrade-stats`

Returns all user upgrade/subscription data and payment logs across the entire forum.

**Required scope:** `upgrades:read`  
**Auth required:** API key only

**Example:**
```
http://localhost:8888/forum/index.php?api/upgrade-stats
```

**Response:**
```json
{
  "userUpgradeActive": [ ... ],
  "userUpgradeExpired": [ ... ],
  "userUpgrades": [ ... ],
  "combinedResults": [ ... ],
  "paymentLog": [ ... ]
}
```

| Key | Description |
|---|---|
| `userUpgradeActive` | All currently active subscriptions (`xf_user_upgrade_active`) |
| `userUpgradeExpired` | All expired subscriptions (`xf_user_upgrade_expired`) |
| `userUpgrades` | Upgrade definitions/tiers (`xf_user_upgrade`) |
| `combinedResults` | Active and expired records that started in the current calendar month |
| `paymentLog` | All payment records with message `"Payment received, upgraded/extended."` |

---

### GET `api/upgrade-stats/user`

Returns donation history and totals for a single user.

**Required scope:** `upgrades:read`  
**Auth required:** API key only

**Parameters:**

| Param | Type | Required | Description |
|---|---|---|---|
| `user_id` | integer | Yes | XenForo user ID |

**Example:**
```
http://localhost:8888/forum/index.php?api/upgrade-stats/user&user_id=1
```

**Response:**
```json
{
  "user_id": 1,
  "months_donated": 6,
  "total_donated": 30.00,
  "donations": [
    {
      "status": "active",
      "user_upgrade_record_id": 12,
      "user_id": 1,
      "user_upgrade_id": 2,
      "start_date": 1700000000,
      "end_date": 1702678400,
      "title": "Monthly Supporter",
      "cost_amount": "5.00",
      "cost_currency": "USD"
    }
  ]
}
```

**Error responses:**

| Status | Reason |
|---|---|
| 400 | `user_id` not provided |

---

### GET `api/trooper-api/version`

Returns the add-on's version, so Troop Tracker knows which features the forum supports. Needs only the API key: no `XF-Api-User` and no scope.

```json
{ "version": "1.4.0", "version_id": 1040070 }
```

---

### POST `api/trooper-api/event-cache`

Troop Tracker calls this after it saves a change to an event. It needs a **super user** API key (a member's or guest key gets a 403) and one parameter, `event_id`. It expires everything the forum cached about that event, for every member, and the upcoming troops and next troop lists; nothing else.

```json
{ "success": true, "cleared": 3 }
```

### POST `api/trooper-api/thread-prefixes`

Troop Tracker calls this (1.3.1) so a forum needs no thread prefix setup. It needs a **super user** API key and `node_ids[]`, the forums the tracker posts event threads in. The add-on makes **Open**, **Full**, **Cancelled** and **Completed** prefixes the first time, allows them in those forums (keeping any other forums they're allowed in), and answers `{"success": true, "prefixes": {"open": 1, "full": 2, "cancelled": 3, "completed": 4}}`. Renaming or recolouring them on the forum is kept; a deleted one is made again. Prefix IDs set in the tracker's XenForo plugin settings win over these.

### POST `api/trooper-api/trooper-style`

Troop Tracker calls this when a trooper picks a theme. It needs a **super user** API key, `user_id` and `theme` (the tracker's theme key, such as `sith`). The member moves to the Troop Tracker style built for that theme, whatever style they were on. 404 `style_not_built` when no style is built for the theme.

### GET `api/trooper-api/block-user`

Blocks or unblocks another user on behalf of the authenticated visitor. Calling it a second time on the same pair **toggles** — it will unblock if already blocked.

**Required scope:** None (visitor session required)  
**Auth required:** `XF-Api-Key` + `XF-Api-User`

**Parameters:**

| Param | Type | Required | Description |
|---|---|---|---|
| `blocked_id` | integer | Yes | User ID of the person to block/unblock |

**Example:**
```
http://localhost:8888/forum/index.php?api/trooper-api/block-user&blocked_id=2
```
Headers:
```
XF-Api-Key: YOUR_API_KEY
XF-Api-User: 1
```

**Response (blocked):**
```json
{
  "message": "User blocked successfully.",
  "blocked": true
}
```

**Response (unblocked / toggled):**
```json
{
  "message": "User unblocked successfully.",
  "blocked": false
}
```

**Error responses:**

| Reason |
|---|
| `blocked_id` not provided |
| Attempting to block yourself |
| Target user not found |
| Not logged in |

---

### GET `api/trooper-api/report-post`

Reports a forum post on behalf of the authenticated visitor. The report is created in the `open` state and appears in the standard moderator report queue.

**Required scope:** None (visitor session required)  
**Auth required:** `XF-Api-Key` + `XF-Api-User`

**Parameters:**

| Param | Type | Required | Description |
|---|---|---|---|
| `post_id` | integer | Yes | ID of the post to report |
| `message` | string | No | Reason for the report (defaults to `"No reason provided."`) |

**Example:**
```
http://localhost:8888/forum/index.php?api/trooper-api/report-post&post_id=1&message=Spam
```
Headers:
```
XF-Api-Key: YOUR_API_KEY
XF-Api-User: 1
```

**Response:**
```json
{
  "message": "Post reported successfully.",
  "report_id": 5,
  "report_state": "open"
}
```

**Error responses:**

| Reason |
|---|
| `post_id` not provided |
| Post not found |
| Validation failed |
| Not logged in |

---

### POST `api/trooper-api/watch-thread`

Watches a thread on behalf of the authenticated visitor.

**Required scope:** `thread:write`  
**Auth required:** `XF-Api-Key` + `XF-Api-User`

**Parameters:**

| Param | Type | Required | Description |
|---|---|---|---|
| `thread_id` | integer | Yes | ID of the thread to watch |
| `email_subscribe` | bool | No | Receive email notifications (default `false`) |

**Example:**
```
POST http://localhost:8888/forum/index.php?api/trooper-api/watch-thread
```
Headers:
```
XF-Api-Key: YOUR_API_KEY
XF-Api-User: 1
```
Body:
```
thread_id=42&email_subscribe=0
```

**Response:**
```json
{
  "success": true,
  "watching": true,
  "email_subscribe": false
}
```

**Error responses:**

| Reason |
|---|
| `thread_id` not provided |
| Thread not found |
| Not logged in |
| Token missing `thread:write` scope |

---

### DELETE `api/trooper-api/watch-thread`

Unwatches a thread on behalf of the authenticated visitor. Safe to call even if the thread is not currently watched.

**Required scope:** `thread:write`  
**Auth required:** `XF-Api-Key` + `XF-Api-User`

**Parameters:**

| Param | Type | Required | Description |
|---|---|---|---|
| `thread_id` | integer | Yes | ID of the thread to unwatch |

**Example:**
```
DELETE http://localhost:8888/forum/index.php?api/trooper-api/watch-thread
```
Headers:
```
XF-Api-Key: YOUR_API_KEY
XF-Api-User: 1
```
Body:
```
thread_id=42
```

**Response:**
```json
{
  "success": true,
  "watching": false
}
```

**Error responses:**

| Reason |
|---|
| `thread_id` not provided |
| Thread not found |
| Not logged in |
| Token missing `thread:write` scope |

---

## API Scopes

Scopes are defined in `_data/api_scopes.xml` and visible under **Admin > Development > API scopes**.

| Scope ID | Used by | Description |
|---|---|---|
| `upgrades:read` | `UpgradeStats` controller | View upgrade and payment data |
| `usergroups:read` | `UserGroups` controller | View user group membership |
| `smilie:read` | `Smilies` controller | View smilies and categories |

The `trooper-api` endpoints (`block-user`, `report-post`) do not use a scope — they use visitor session authentication instead. The `watch-thread` endpoints require the `thread:write` scope.

---

## Development — CLI Commands

Run from the XenForo root directory (`/path/to/forum/`).

```bash
# Import all addon XML data into the database
php cmd.php xf-dev:import --addon "ObsidianSlicers/TroopTracker"

# Rebuild all caches after importing
php cmd.php xf:rebuild-caches

# Export current DB state back to _data XML files (after making changes in admin panel)
php cmd.php xf-dev:export --addon "ObsidianSlicers/TroopTracker"
```

---

## Automatic Deploy

Every change merged to `main` goes live on the forum by itself, the same way Troop Tracker deploys. The **Deploy to the forum** workflow (`.github/workflows/deploy.yml`) uploads the add-on and `deploy/` to the forum server over SSH, then runs `deploy/deploy.sh` there, which:

1. Checks `addon.json` and every PHP file for syntax errors, so a broken file never reaches the forum.
2. Puts the add-on folder into `src/addons/ObsidianSlicers/TroopTracker`, replacing the old folder so files removed from the add-on go too (development output and release zips are left out).
3. Runs `xf:addon-install` the first time, `xf:addon-upgrade` when `version_id` in `addon.json` went up, and `xf:addon-rebuild` otherwise, so `_data` changes land even without a new version.

If the checks fail, or the rebuild fails, the forum keeps the previous files. If an install or upgrade fails part way, the new files stay and the log says how to finish it.

You can also run it by hand from **Actions > Deploy to the forum > Run workflow**, or from a copy of this repository on the server with `deploy/deploy.sh /path/to/forum`.

### Releasing a new version

Bump the version for any change other garrisons should install: `php cmd.php xf-addon:bump-version ObsidianSlicers/TroopTracker`, or raise `version_id` and `version_string` in `addon.json`. When that reaches `main`, the **Publish a release** workflow (`.github/workflows/release.yml`) builds the install zip and publishes it as a GitHub release named after `version_string` (a version with a space, like `1.4.0 Beta 1`, is marked as a pre-release), with the merged pull requests as its notes. A version that already has a release is skipped, so changes without a bump still deploy to the forum but publish nothing.

The zip is built by `deploy/build-release.php`, which needs only PHP with the zip extension, not a XenForo install. It makes the same zip as XenForo's `xf-addon:build-release` (every add-on file except `_output`, `_releases`, `_build` and dot files, plus `hashes.json`), so you can also build one yourself with `php deploy/build-release.php <output folder>`.

### One-time setup

In this repository's **Settings > Secrets and variables > Actions**:

| Type | Name | Value |
|---|---|---|
| Secret | `FORUM_HOST` | The forum server's address |
| Secret | `FORUM_USER` | The SSH user to deploy as |
| Secret | `FORUM_SSH_KEY` | That user's private SSH key |
| Variable | `FORUM_DIR` | The XenForo folder on the server (the one with `cmd.php`) |
| Variable | `ADDON_CLONE_DIR` | A folder of its own, outside the website, that each deploy uploads to and empties first, e.g. `/home/admin/troop-tracker-xenforo-addons` |
| Variable | `FORUM_PHP` | Optional: the PHP binary to use, when it isn't `php` |

If the forum is on the same server as Troop Tracker, the secrets are the same values as Troop Tracker's `LIGHTSAIL_HOST`, `LIGHTSAIL_USER` and `LIGHTSAIL_SSH_KEY`.

The SSH user needs PHP, `tar`, and write access to `src/addons/ObsidianSlicers/` and `internal_data/` in the forum folder.

#### When the forum's files belong to the web server's user

XenForo rewrites its compiled templates in `internal_data/code_cache` on every install, upgrade and rebuild, and the ones the forum compiled itself belong to the web server's user (usually `www-data`). If the SSH user can't write them, install the **runner** once, as root, from the uploaded copy (`ADDON_CLONE_DIR`):

```bash
sudo bash /home/admin/troop-tracker-xenforo-addons/deploy/install-runner.sh \
    --forum-dir /var/www/html/boards --deploy-user admin
# add --web-user www-data if it can't tell, and --php /usr/bin/php8.3 for another PHP
```

It installs:

- `/usr/local/sbin/troop-tracker-xf`, a copy of `deploy/xf-runner.sh`, owned by root so the deploy user can't change it.
- `/etc/troop-tracker-xf.conf`, owned by root, with the forum folder, the web user and the PHP binary. The runner takes nothing else from the deploy.
- `/etc/sudoers.d/troop-tracker-xf`, which lets the deploy user run only that script, only as the web user, and only as one of:
  - `preflight`
  - `state`
  - `install`, `upgrade` or `rebuild` of `ObsidianSlicers/TroopTracker`

  No shell, no other command and no other add-on.

The installer reaches the server with a deploy, so the first time goes like this:

1. Merge to `main`, or run the workflow. The deploy uploads the files to `ADDON_CLONE_DIR`, then its preflight stops with "Nothing was changed" and prints the install command with your paths.
2. Run that command on the server with `sudo`.
3. Run the workflow again from **Actions > Deploy to the forum > Run workflow**.

If XenForo shows the add-on with **Action pending** from an earlier failed deploy, clear it first: run the waiting jobs in the admin panel (Tools > Run job), or use **Rebuild** from the add-on's menu. The deploy doesn't repair a half-finished action.

Run it again after changing the forum folder, the web user or PHP, or when `deploy/xf-runner.sh` changes. It ends with the runner's permission check.

Every deploy starts with a permissions preflight and stops with "Nothing was changed" if anything is wrong:

- The SSH user can replace the add-on folder and its staging folder.
- Without the runner, it can write XenForo's cache. If it can't, the preflight names the runner command to run.
- With the runner, the rule works, the runner is set up for this forum, and the web user can write `internal_data` and `data` and read the add-on.

Other garrisons' forks skip the workflow.
