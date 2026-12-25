# Zocial — Wireframes (Core Pages)

ASCII wireframes, desktop 1440px → mobile 375px. Design tokens: see
requirement.md §9. Legend: ▣ avatar/img, ≡ text line, [btn] button.

## 1. Feed (logged in)
DESKTOP (3-col):
```
┌────────────────────────────────────────────────────────────────────┐
│ [Z logo]      (🔍 Search Zocial........................)   🔔3 ✉2 ▣ │
├──────────┬───────────────────────────────────┬─────────────────────┤
│ ▣ Alex   │ ┌───────────────────────────────┐ │ Sponsored/Shortcuts │
│ ≡ Friends│ │ ▣ Alex  Hey there...          │ │ ┌─────────────────┐ │
│ ≡ Groups │ │ ┌───────────────────────────┐ │ │ │ Contacts        │ │
│ ≡ Market │ │ │ ▣ What's on your mind?    │ │ │ │ ▣ Mia    ●online│ │
│ ≡ Saved  │ │ └───────────────────────────┘ │ │ │ ▣ Jordan  ●     │ │
│──────────│ ├───────────────────────────────┤ │ │ ▣ Priya   ○     │ │
│ ▣ MyGrp1 │ │ ▣ Mia · 2h · 🌐                │ │ └─────────────────┘ │
│ ▣ MyGrp2 │ │ ≡ Post text content            │ │ People you may know │
│ ▣ Settings│ │ ┌────┐┌────┐┌────┐            │ │ ┌─────────────────┐ │
│          │ │ │▣img││▣img││▣vid│            │ │ │ ▣ Sam  6 mutual │ │
│          │ │ └────┘└────┘└────┘            │ │ │ [Add Friend]    │ │
│          │ │ ♥12 💬4 ↗2                     │ │ └─────────────────┘ │
│          │ ├───────────────────────────────┤ │                     │
│          │ │ (next post...)                │ │                     │
└──────────┴───────────────────────────────────┴─────────────────────┘
```
MOBILE: top bar (logo, 🔔, ▣) → composer → post cards full width →
bottom tab bar: [🏠] [🔍] [➕] [👥] [☰]

## 2. Auth (login / register)
```
Single centered card, brand gradient background:
   ┌──────────────────────┐
   │       Z logo         │
   │  Connect. Share.     │
   │       Belong.        │
   │ ┌──────────────────┐ │
   │ │ ≡ email          │ │
   │ │ ≡ password       │ │
   │ └──────────────────┘ │
   │ [     Log In       ] │
   │  Forgot password?    │
   │ ──── or ────         │
   │ [ Create new account ]│
   └──────────────────────┘
Register adds: name, username, confirm password, terms checkbox.
```

## 3. Profile
```
┌────────────────────────────────────────────┐
│ ▣▣▣▣▣▣▣▣▣▣▣▣▣ cover photo (400px)          │
│   ▣(big avatar)                            │
│   Alex Kumar  @alexk          [Edit] [⋯]  │
│   ≡ bio text                               │
│   📍 Jakarta · 🔗 alexk.dev                │
│ ── Posts(12) Friends(48) Groups(3) ─────── │
│ (composer for self) | post cards column    │
```
Tabs: Posts / About / Friends / Photos. Visitors see Add Friend /
Following / Message actions instead of Edit.

## 4. Messages
```
┌───────────────┬─────────────────────────────┐
│ ✉ Messages 🔍 │ ▣ Mia              ● online │
│───────────────│─────────────────────────────│
│ ▣ Mia    hi!  │      ┌───────────────────┐  │
│   2m   (2)    │      │ Hey, are we still │  │
│ ▣ Jordan      │      │ meeting Friday?   │  │
│   1h          │      └───────────────────┘  │
│ ▣ Priya   ok  │  ┌───────────────────┐      │
│   3d          │  │ Yes! 7pm as usual │      │
│               │  └───────────────────┘      │
│               │ ┌─────────────────────────┐ │
│               │ │ Type a message...  [➤] │ │
│               │ └─────────────────────────┘ │
└───────────────┴─────────────────────────────┘
Mobile: list ↔ thread as two stacked routes w/ back arrow.
```

## 5. Notifications dropdown + page
```
🔔(3) → ┌────────────────────────────┐
        │ Notifications  Mark all read│
        │ ▣ Mia liked your post   2m  │
        │ ▣ Sam sent request     1h   │
        │ ▣ Jordan commented     3h   │
        └────────────────────────────┘
Full page: same rows, grouped by day, unread highlighted.
```

## 6. Groups
```
Discover: grid of cards [cover ▣, name, 👥1.2k, Public, [Join]]
Group page:
┌────────────────────────────────────────┐
│ ▣▣▣ cover ▣▣▣                          │
│ 🛡 Alpha Design Group  🔒 Private      │
│ 👥 128 members · by ▣ Alex             │
│ [Join][Leave] · [⋯ admin]             │
│ ─ Posts | Discussions | Members | About│
│ ▣ composer(group-scoped)               │
│ post cards ...                         │
```

## 7. Search results
```
🔍 "design"  → [All] [People] [Posts] [Groups]
People: rows ▣ name @user mutuals [Add Friend]
Posts : post cards w/ highlighted term
Groups: group cards
```

## 8. Settings
Left nav column: Account | Profile | Privacy | Notifications | Deactivate
Each panel is a sectioned card form with [Save changes] button.

## Interaction notes
- Sticky top bar on scroll; left/right columns sticky on desktop ≥1280px.
- Post composer expands into modal on click (mobile) / inline (desktop).
- Image click → lightbox; video → inline player w/ 1.25x option.
- Skeleton shimmer while feed loads; infinite scroll sentinel at bottom.
- Toast (bottom-right) for optimistic action failures with retry.
