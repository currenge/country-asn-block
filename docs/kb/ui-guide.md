# Admin UI guide

- One top-level menu **Country Block** (dashicons-shield), one page, tabs in working order: Overview · Blocking rules · Lists & export · Lock-out safety · Database · IP detection · Server level (advanced) · Help & legal.
- First run: the "Getting started" checklist is shown at the top of the Overview until a database is installed, rules exist and blocking is on; step 1 has its own "Download now" button.
- Every form works without JavaScript. JavaScript (no jQuery) adds: country search with chips, ASN chips with "look up & add", unsaved-changes warning, sticky Save button, table filter, Test an IP, chunked uploader with retries.
- Accessibility: visible labels or aria-labels on every control, a separate polite live region for counts, focus kept after removing a chip, 24 px chip targets, `dir="ltr"` on IP/CIDR fields and code, logical CSS properties for RTL, status never by colour alone.
- Copy rules: say what a setting does to visitors, in plain English; warnings before risky choices (allow-only mode, blocking your own ASN, server level has no admin bypass).
- Messages after actions are stored per user (transient), never taken from the URL.
