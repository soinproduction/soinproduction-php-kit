# Content access (opt-in)

Reusable download actions in the native WordPress Link dialog and form-gated
Universal Media. Requires Contact Form 7 for gated actions, OpenSSL, and the
WordPress HTML API for rich-text link transformation. Existing links and media
keep their defaults until the feature is explicitly enabled.

Enable in the consuming theme’s Kit configuration:

```php
'plugins' => [
    'sp-content-access' => [
        'modal_post_type' => 'your_modal_type',
        'modal_form_field' => 'your_cf7_selector',
        'modal_id_prefix' => 'modal-',
        'days' => 30,
    ],
],
```

The theme owns modal records, their rendering and styling. The module never
registers a project-specific post type or ACF field key. Alternatively provide
modal records with the `sp_content_access_modals` filter; each record contains
`id`, `title`, `selector` (DOM ID without #) and `form` (CF7 form ID).

## Links

In the native Link dialog, enter the actual file URL, choose **Action → Download**,
and optionally select a **Form modal**. No modal means a direct download. The
same modal and CF7 form can serve multiple files; the selected link determines
the material. Keep the CF7 Submit Action at its ordinary/default setting.

ACF Link arrays retain `url`, `title`, `target` and add flat `_sp_download` and
`_sp_modal` properties. The original file URL remains stored. Frontend formatting
returns a signed download endpoint in `url`; existing templates reading that
property work without adding attributes. The admin editor sees the original URL.
Native WYSIWYG/HTML links store `data-sp-download="1"` and `data-sp-modal="ID"`.
`the_content` and `acf_the_content` transform these marked links. A template that
outputs unformatted raw HTML must pass it through `sp_content_access_content()`.

## Media

Set `allow_form_gate => 1` on an `sp_universal_media` field (or enable **Allow form
gate** in its settings). The editor then has **Access → Public / Form required** and
**Form modal**. Stored value:

```php
'access' => ['enabled' => 1, 'modal_id' => $selected_modal_id],
```

The gate is shared across responsive breakpoints. Disabling it preserves the
media and chosen modal. An enabled gate with a missing/unpublished modal stays
closed. Closed players do not output their source URL or iframe in the HTML;
the descriptor is authenticated and encrypted. Successful CF7 delivery returns
the player HTML. `sp:media:ready` lets a theme initialise its custom player UI.
Before opening a modal the runtime dispatches the cancelable
`sp:content-access:open` event. By default it uses `window.modalManager.open/close`
or a native dialog. The event’s detail contains `modal` and `trigger`.

The modal picker supports arrow keys, Home/End, type-ahead, Enter, Escape and
clicking outside. It keeps the original select as the stored value. Media
controls initialise on both first render and ACF append; no field keys change.

## Access and scope

Only CF7 `mail_sent` grants access. Validation, spam and mail failures do not.
An HttpOnly, SameSite=Lax cookie remembers the individual material for the
configured number of days. Changing a poster, crop or CSS class keeps access;
changing the material, modal or form isolates it. Signed descriptors cannot
supply an arbitrary visitor-controlled file URL to the download endpoint.
External downloads use `wp_safe_remote_get`, with a 100 MB default limit
(`sp_content_access_download_limit` filter). Local attachments stream directly.

This is lead collection, not private file storage: an original public upload
URL remains public. Configure mail recipients and business-email rules in the
consumer/form; the shared module imposes no project-specific validation policy.

Tests: `php tests/content-access.php`, `node tests/content-access-admin.js`,
`php tests/universal-media.php`, `php tests/cf7-render-options.php`.
