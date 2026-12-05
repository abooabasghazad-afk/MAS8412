# MAS frontend

This source was recovered from `.trash/MAS-main/frontend`. It is not identical to
previously deployed `public_html` assets. Build and visually verify it before
replacing a deployed frontend.

```sh
npm ci
npm run build
```

The build output is in `dist/` (not committed). Deploy the generated `index.html`
and its `assets/` together and proxy `/api` to the Laravel backend. Run the
Laravel migrations before deploying this frontend. Never copy local `.env`,
secrets, or build dependencies into the public directory.

## Work in progress

Room formats are editable presets for existing timer and file features; they do
not implement voting or debate rules. XLSX import fills only unused speaker
slots, is limited to 100 rows, and does not overwrite existing speakers. Export
uses the same five-column format as the downloadable template. Support shows
the latest 200 messages per conversation and requires authenticated users;
only administrators can read and reply to other users' conversations.

Screen sharing, complete English and Arabic translations, advanced admin
operations, and additional site and layout settings are not yet implemented.
