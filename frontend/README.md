# MAS frontend (work in progress)

The source was recovered from `.trash/MAS-main/frontend`; it differs from the
previously deployed `public_html` assets. Build and verify it before replacing
an existing deployment. The translation of English and Arabic is incomplete.

```sh
npm ci
npm run build
```

Output is in `dist/` (not committed). Deploy the generated `index.html` and
`assets/` together; route `/api` to Laravel and other application routes to
`index.html`. Run Laravel migrations first. Do not copy `.env`, secrets, or
build dependencies into the public directory.

## LiveKit Cloud setup and limitations

Configure `LIVEKIT_URL` (a `wss://` Cloud URL), `LIVEKIT_API_KEY`, and
`LIVEKIT_API_SECRET` in the backend's private environment. Never put the
secret in the frontend or in Git. Rebuild Laravel's config cache after setting
these values. Screen sharing requires HTTPS, a browser supporting
`getDisplayMedia`, and a public-enabled MAS room. Viewers connect explicitly;
the room owner and authenticated speaker devices can publish screen video, not
device audio. A viewer token cannot publish. Ensure the deployment's CSP permits
connections to the Cloud websocket and any LiveKit media/ICE endpoints, and that
firewall and provider configuration support WebRTC. Service quotas, bandwidth,
cost and a 100-viewer load test must be verified with the actual deployment.

**Security limitation:** rotating a public room token moves new connections to a
new LiveKit room, but it does not forcibly disconnect already-connected clients
or revoke already-issued LiveKit tokens. Token expiry is 10 minutes for new
connections; expiry alone does not terminate an existing LiveKit connection.
Do not rely on turning off public access, rotating a link, or ending a speaker
session to immediately remove existing viewers/publishers. Provider-side
participant removal and revocation must be implemented and tested before use
for confidential or production-sensitive broadcasts.

## Current functionality

Room formats are editable presets for existing timer and file features, not
voting or debate automation. XLSX import fills only unused speaker slots,
accepts up to 100 rows and never overwrites existing speakers. Support displays
the latest 200 messages and is available only to signed-in users and admins.
The admin can change roles and delete users or rooms with confirmation; deletion
queues stored objects for cleanup. Settings for appearance, text size and timer
alerts are stored in the current browser. The navbar adapts to narrow screens.

Full localization, more specialized room workflows, a manually selectable
mobile/desktop layout, and production verification of screen sharing remain to
be completed.
