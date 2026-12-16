# SP Content Admin

Maintains a restricted `content_admin` role based on Administrator capabilities while denying plugin-management operations. It also hides inaccessible admin menu and toolbar entries.

Enable it with `sp-content-admin`. Use `sp_is_content_admin()` when project code needs to identify this role. Capability enforcement remains server-side through `map_meta_cap`; hiding UI is only a secondary measure.

Explicitly disabling the module with `_sp-content-admin` triggers a check on the next administrator visit to wp-admin or WordPress boot through WP-CLI with the theme loaded. Kit removes Content Admin only when no user on the current site has the role. If it was the default, Kit first selects Subscriber. Assigned roles are retained and checked again on later visits. Omitting the module from configuration does not request removal.
