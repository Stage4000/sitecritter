# Support links on a host page

After installing the existing Support embed script for a site, additional page
links can open its existing support dialog. This works for marked links added
later by a page router or component as well as links present at load.

Use the same public site key and exact widget URL as the installed script:

```html
<a data-sitecritter-support="PUBLIC_SITE_KEY"
   href="https://PANEL_ORIGIN/support-widget.php?site=PUBLIC_SITE_KEY"
   target="_blank" rel="noopener noreferrer">Ask support</a>
```

A normal primary click or keyboard Enter opens the already installed dialog.
The iframe stays lazy until the first opening; further links reuse it and retain
the current conversation/draft. Closing returns focus to the link that opened
it, or to the generated floating launcher if that link was removed or hidden.

Only explicitly marked anchors whose key and complete widget URL match that
script are enhanced. Unmarked links, other sites/URLs, named-window targets,
download links, modified clicks and clicks already cancelled by the host keep
their ordinary behavior. The floating launcher remains available in the default embed mode.
Without working scripts, stylesheet or native dialog support, ordinary links
remain usable; keep a suitable href, target and rel fallback.

The link contains a public widget key, not a visitor conversation capability.
This adds no host-page content inspection, message sending, authentication,
workspace/site activation or provider integration. Existing iframe origin,
sandbox, CSP and postMessage source/origin checks remain in force.

## Use only the links you place

In Support settings, select an existing widget site and choose **Only the
support links you place** under **Support launcher on your website**. Use the
generated embed code, or add `data-launcher="links-only"` to the existing
script tag. The choice only updates the code shown in the panel; it does not
save a setting, activate the widget, or change any existing installation.

Keep at least one marked link with the exact widget URL on the host page.
The script does not insert a floating button or hide the host’s ordinary
links in this mode. Additional links added by navigation can open the same
lazy dialog. Closing returns keyboard focus to the opener or another
visible matching link if the opener was removed. If enhancement is blocked,
the existing href can still open support in a new tab. The default snippet,
including existing Builder publications, is unchanged.
