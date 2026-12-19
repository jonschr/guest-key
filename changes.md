# Changes

## 0.3.5 — 2026-12-19

- Check for the Block Runner skill before block writes, use it when installed, and strongly recommend installation only when missing. Keep installation optional and respect prior declines.
- Recommend updating the underlying theme or shared style defaults when body text, headings, links, buttons or spacing need repeated corrections. Explain sitewide scope and preserve intentional overrides.
- Verify existing pages and newly inserted unstyled content, and review block-validation warnings and Custom HTML fallbacks before saving.

## 0.3.4 — 2026-12-07

- Allow existing and newly created administrator application passwords to discover and use Guest Key REST and MCP tools without a temporary grant or enabled shared access. Native WordPress permissions and credential revocation apply.
- Keep the managed MCP Adapter available after temporary-key expiry or revocation. Preserve expiry, site scope and access restrictions for Guest Key-issued passwords; temporary browser sign-in still requires a Guest Key-issued password.
- Document regular application-password connection URLs and the distinction between native password revocation and temporary Guest Key revocation.

## 0.3.3 — 2026-12-04

- Expand `post acf list/get/validate/update` from text-only values to standard ACF value fields, including URLs, numbers, choices, image/file/gallery, references, groups, repeaters, flexible content and clones. Preserve ACF form authorization, native validation, attachment restrictions and save hooks; verify child storage and deletions.
- Support applicable ACF fields on attachments, and document individual gallery-image replacement and native media alt-text/caption editing. Conditional display logic is not treated as a permission denial. Generic metadata writes retain ACF protection.

## 0.3.2 — 2026-11-20

- Add `post acf list/get/validate/update` and the `guest-key/manage-acf-fields` ability for applicable top-level ACF text fields using ACF form restrictions, preparation, validation and save hooks. Require ACF 6.8.11+, preserve public REST settings and reject unsupported fields.
- Explain ACF-owned generic metadata denials and clarify that earlier metadata authorization does not imply final capability approval.

## 0.3.1 — 2026-11-18

- Show Change owner first, then reveal the administrator dropdown with Confirm change and Cancel actions.
- Align the ownership controls and preserve wrapping on narrow screens.
- Restore focus and clear the selection when cancelling an ownership change.

## 0.3.0 — 2026-11-18

- Make Guest Key free with local administrator authorization. Remove commercial licensing, trials, email verification, purchase matching and provider requests. Add no telemetry.
- Give the installing administrator immediate ownership. Let enabled administrators grant and revoke access, while protecting the current owner.
- Add Change owner so the owner can transfer ownership to another eligible administrator. The previous owner retains shared access and can subsequently be hidden.
- Migrate identifiable ownership and existing sharing locally. Offer explicit setup when ownership cannot be identified; preserve existing credential expiration and site isolation. Retain inert licensing records until after rollout.
- Reset access when the owner is deleted or loses the administrator role. Revoke site-issued temporary credentials and let another administrator set up Guest Key again.
- Simplify administrator controls while retaining the 1.5-second save debounce, temporary-access restrictions, source protection and native WordPress permissions.

## 0.2.13 — 2026-11-17

- Retry outstanding MCP setup errors once after a plugin update on the next normal administrator visit. Add a nonce-protected Retry MCP setup action without issuing another credential.
- Clear the active setup warning on success, retain historical diagnostics, and replace stale errors with the latest failure when a retry fails.
- On new installations, hide Guest Key from other non-owner administrators after the first successful paid-license activation. Record the activating owner as their contact.
- Preserve existing installations, reactivation state, purchased-license owners and later visibility choices.

## 0.2.12 — 2026-11-17

- Block plugin, theme and WordPress core changes through temporary Guest Key credentials and browser sessions. Preserve normal administrator maintenance, read-only inventory and media uploads.
- Exclude Guest Key implementation files and canonical symlink aliases from file listing, reading and searching. Keep bundled Markdown guides and skills discoverable.
- Prevent temporary API access from changing the configured access duration. Distinguish site filesystem setup policy from temporary-access restrictions in diagnostics.
- Surface professional WordPress editing guidance in connection instructions and command help: editable content, limited HTML exceptions, theme tokens, local code development and recovery planning.

## 0.2.11 — 2026-11-17

- Give hidden administrators a contact, purchase and own-license activation page. Purchased-license owners always retain the toolbar and full settings.
- Let license owners manage one shared access list for other administrators; the last saved selection applies. Preserve legacy sharing until the first save.
- Use mutually exclusive shared-access and hide options with a 1.5-second save debounce.
- Recommend the optional Block Runner skill for Gutenberg work, with guidance for agents without skills or local tooling.
- Refresh the README around fast, temporary WordPress access; sanitize public QA notes and remove unused UI strings.

## 0.2.10 — 2026-11-17

- Debounce toolbar visibility and license-sharing changes for 500 milliseconds, saving the final selections together and avoiding requests when changes are reversed.
- Install the official MCP Adapter from WordPress.org’s canonical release ZIP through the native installer, removing the fragile plugin-information URL check.
- Copy the diagnostics already displayed on screen directly to the clipboard, without waiting for a server request. Retain manual-copy fallback when clipboard access is blocked.

## 0.2.9 — 2026-11-11

- Include the client or service information URL in copied User-Agent instructions before the first HTTP request. Preserve agent-neutral wording, unchanged interactive browser user agents, and the fallback for tools without custom headers.

## 0.2.8 — 2026-11-05

- Normalize numeric-string post IDs in scoped metadata authorization. Add post/field/capability/readonly denial diagnostics without bypassing explicit native field restrictions.
- Add per-administrator toolbar visibility alongside automatic sharing controls. Hiding removes shared licenses across owners and prevents new shares; individual licenses and settings remain available.

## 0.2.7 — 2026-11-04

- Save license sharing automatically, group billing with license actions, and hide manual checks for active owned licenses.
- Remove the redundant Connection details section from settings; retain the copied connection bundle and diagnostics.
- Explain inactive access when Copy Guest Key is clicked, highlight the licensing fields, and retain expired-trial and license guidance.
- Open Guest Key settings after an individual dashboard activation. Preserve bulk/network activation workflows, updates, and activation errors.

## 0.2.6 — 2026-10-30

- Add cron event listing, recurrence inspection, scheduling, immediate execution and deletion using native WordPress APIs.
- Add installed/current-theme inspection commands; retain plugin and theme package management.
- Allow complete term-metadata reads without per-field write authorization; retain term write checks and user-meta protections.
- Block account creation/deletion and sensitive user changes through Guest Key, direct REST, REST batches and temporary browser sessions. Retain basic profile edits through the API.

## 0.2.5 — 2026-10-29

- Licenses and trials belong to the activating administrator. Owners can share paid access with selected administrators, and separate licenses can coexist on one site.
- Migrate existing licenses by purchase/trial email where possible; offer an explicit claim when no administrator matches.
- Read every stored metadata field on editable posts. Allow unregistered underscore custom-field writes while retaining native field authorization, readonly schemas, validation and sanitization.
- Resume file listing and search after result, byte, entry or time limits using signed cursors. Add directory-depth controls and clearer pagination/parameter help.
- Include valid editable post types in unknown-type errors and retain cross-type searches with post_type any.
- Use tool-neutral connection instructions, a read-only JSON example and an optional “[site name] edits” thread title. Align the copy icon with its button label.
- Fix stale-license refresh during key creation and preserve wrong-site credential errors before checking licensing.

**Upgrade:** Existing licenses are assigned to one administrator, not automatically shared with every administrator. Visit Guest Key settings after updating to confirm ownership or claim an unmatched license, then select administrators who should share access. Older plugin versions cannot read the new account-scoped license storage; restore the pre-upgrade database and plugin together if a rollback is needed.

## 0.2.4

- Start a three-day trial after email verification; existing trials keep their expiration.
- Put licensing first in a compact two-column settings layout, with a highlighted setup card, side-by-side key and email entry, and a larger technical inventory.
- Use visible license-key entry for TextExpander. Saved licenses show status and actions instead of a key field until removed.
- Check for matching purchases automatically in the background, including toolbar hover, without a separate purchase-check button.
- Show access expiration in the browser’s local time zone, with clearer Claude and Codex paste instructions.
- Choose access duration with a readable hours/minutes label and a 15-minute slider. Keep the 30-minute to 24-hour bounds and two-hour default.
- Use the current WordPress accent on hover with white text and animated copy feedback.
- Support post_type any for cross-type searches, retain authorization restrictions, and include registered post type names in command help.

## 0.2.3

- Add Show key and Hide key controls to license entry, so TextExpander can be used while the key is visible.
- Keep password entry as the default. Replace the input when toggling to avoid Chrome retaining Secure Input on a revealed password field.
- Disable autocomplete and text corrections for license keys; preserve separate six-digit email-code validation.

## 0.2.2

- Simplify the Copy Guest Key dropdown to a native Settings link; keep one-click copying on the toolbar action.
- Move license entry, status checks, removal and billing into the settings page.
- Close and clear the setup panel after activation. Label licensed settings License, without trial wording or an active-license renewal prompt.
- Preserve trial onboarding, expired-trial activation and keyboard navigation.

## 0.2.1

- Clarify the two-hour default in the plugin description and version-details description. Access duration remains configurable from 30 minutes to 24 hours.

## 0.2.0

- Start a free 24-hour trial after verifying your email with a six-digit code.
- Automatically activate purchases made with the verified trial email, including after trial expiry; retain manual license entry and removal.
- Manage setup, licensing and connection feedback in the Copy Guest Key toolbar dropdown, with a 24-hour dismissal.
- Choose an access duration from 30 minutes to 24 hours; the default remains two hours, existing keys retain their expiry, and trial/license expiry caps all access.
- Enforce licensing and temporary-session boundaries without exposing license keys or tokens to agents or browser UI state.

## 0.1.5

- Fix MCP dependency installation, theme installation and update error handling by using WordPress’s AJAX upgrader skin.
- Add administrator-only copyable diagnostics under Tools → Guest Key, with runtime versions, adapter status and filesystem policy.
- Retain the most recent MCP setup failure with its UTC time and error code after recovery; redact URLs, paths, authorization headers and application passwords in diagnostic reports.
- Keep static JSON updates and native REST/browser access available independently of MCP setup.

## 0.1.4

- Require the administrator role on the current site as well as manage_options for all Guest Key UI, credential creation, abilities, REST/MCP access and browser sessions.
- Hide Guest Key menus, toolbar controls, notices and assets from other roles, including custom roles with admin-like capabilities.
- End existing temporary-key access immediately when the administrator role is removed, even if capabilities remain.
- On multisite, require the administrator role on the issuing subsite in addition to super-administrator status.
- Add regression coverage for role boundaries, valid-session AJAX denial and REST/MCP/browser access after role removal.

## 0.1.3

- Reduce the technical inventory to a compact searchable list with a 240px height limit; open full descriptions, endpoints and schemas on demand.
- Include agent-identifying User-Agent instructions and a T3 Code example in copied connection details, with guidance for resolving actual client/version, agent and model.
- Preserve interactive browser headers and explain unknown metadata and unsupported header controls.

## 0.1.2

- Simplify the connection page around creating, copying and revoking six-hour access; collapse connection details and the searchable technical inventory.
- Rename the toolbar action to Connect agent and explain how to paste connection details into a local agent.
- Explain unavailable application passwords, hide inactive revocation actions and preserve accessible status updates.
- Resolve lazy REST authentication before WordPress checks application-password errors, including expired credentials on public routes.
- Fix narrow-screen inventory overflow and verify fresh installation, native workflows and multisite credential boundaries.

## 0.1.1

- Compact command help and execution over native REST and two MCP tools, with focused schemas and automatic provider ability discovery.
- Run up to 20 sequential commands with references to earlier results; combine post content, metadata, terms and featured images in one operation, with explicit partial-failure reporting.
- Preserve GET/OPTIONS parameters and nested REST field filtering; publish command schemas through native OPTIONS discovery.
- Keep native REST and browser access available when MCP setup fails, with explicit MCP readiness reporting.
- Add structured native site options, active-theme modifications, user metadata and term metadata with registered validation and protected access records.
- Load original design guidance on demand: visual direction, typography, color, layout, motion, imagery, editable WordPress implementation and rendered-page review.
- Add read-only wp-content browsing, chunked source reads and literal text search over authenticated REST and commands, with canonical path checks and bounded scans.
- Copy direct command URLs alongside the native REST credentials, browser sign-in and optional MCP endpoint.

## 0.1.0

- Native WordPress REST application-password access with credential rotation and six-hour expiry; MCP and browser sign-in remain additional options.
- Automatic official MCP Adapter setup and native API restrictions on direct file editing and additional application-password creation.
- 26 admin abilities for content, accounts, settings, media, navigation, templates, plugins, themes, and updates, including native custom post type, taxonomy, and post-meta operations without REST exposure or direct file-editing tools.
- Browser sign-in using the same temporary credential, with native sessions bound to key expiry and revocation.
- Automatic registered abilities and MCP Adapter server inventory with source attribution, schema search, and modal inspection.
