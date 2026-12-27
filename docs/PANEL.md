# The panel

Eight sections. Screens that belong together are tabs inside one section.

| Section | Screens |
|---|---|
| Home | What needs you, key numbers, recent campaigns |
| Inbox | Chats, person details, quick replies |
| Campaigns | Campaigns · Automations · Calendar · Polls |
| People | People · Audiences · Tracking links |
| Bot | Messages · Menu buttons · Auto replies |
| Rewards | Overview · Promo codes · Withdrawals · Wallets · Setup |
| Reports | Results and growth |
| Settings | General · Delivery · Team · Activity log |

![Home](preview/home.jpg)
![Inbox](preview/inbox.jpg)
![New campaign](preview/campaign.jpg)
![Home on a phone](preview/phone.jpg)

## How it is built

- `app/Filament/Support/Workspace.php` is the only map of the panel. The sidebar, tabs,
  phone bar and search all read it, and each role sees only screens it may open. To add a
  screen, add one line there.
- `public/css/fifabot.css` holds the whole design: colours for light and dark, spacing,
  components and the Filament skin. It is plain CSS and needs no build step.
- `resources/views/components/kb/` holds the shared pieces: card, stat, badge, avatar,
  chart, Telegram preview, empty state.
- Fonts (Figtree, Noto Sans Ethiopic) and avatars are served from the app. The panel
  loads nothing from other sites.

## Writing for the panel

Say what a thing does in the words a marketer uses. One idea per sentence. No codes,
queue names or internal terms outside Settings → Delivery and Settings → Advanced.
