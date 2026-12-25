# Zocial — Coding Standards & Conventions

## PHP / Laravel
- PSR-12, enforced by Laravel Pint (`./vendor/bin/pint`) in CI/pre-commit.
- PHP 8.5 features allowed: readonly properties, enums, first-class
  callable syntax. Prefer typed properties and return types everywhere.
- Laravel conventions:
  - Validation lives in Form Requests, never inline in controllers
    (except trivial one-field PATCHes).
  - Authorization lives in Policies (`PostPolicy`, `GroupPolicy`...);
    controllers call `$this->authorize(...)` or `Gate`.
  - Business logic in `app/Services/` classes (e.g. `FeedService`,
    `FriendshipService`, `MediaService`); controllers stay thin.
  - JSON payloads use API Resources; never return raw Eloquent models.
  - DB writes touching multiple tables run inside a transaction.
  - Counters (`likes_count`, etc.) updated with atomic
    `increment()`/`decrement()` inside the same transaction.
  - Events/notifications dispatched to the queue, never synchronous.
- Eloquent:
  - `$fillable` whitelist on every model.
  - Always eager-load (or `withCount`) to prevent N+1; verify with
    `DB::listen` debug or Laravel Debugbar during development.
  - Soft deletes on User, Post, Comment, Message, Group.
- Migrations are the single source of schema truth; never edit run
  migrations — add new ones.
- No raw SQL with string interpolation; use query builder bindings.

## TypeScript / React
- `strict: true` in tsconfig; `noUncheckedIndexedAccess: true`.
- ESLint (flat config) + Prettier; run via `npm run lint` before commit.
- Components: PascalCase files, one component per file; props typed with
  `interface {Name}Props`; no `React.FC`.
- Pages live in `resources/js/Pages/**` mirroring routes; shared building
  blocks in `resources/js/Components/**` (UI primitives in `Components/UI`).
- Inertia: use `<Link>`/`router.visit`; partial reloads
  (`router.reload({ only: [...] })`) for feed/news columns.
- Optimistic UI for like/follow buttons with rollback on error.
- API types generated/hand-maintained in `resources/js/Types/` matching
  Laravel Resources field-for-field.
- Hooks: custom hooks in `resources/js/Hooks/` (`usePoll`,
  `useOptimisticLike`, `useFlash`).
- Styling: Tailwind utilities only; no ad-hoc CSS files except
  `resources/css/app.css` for tokens/base. Brand colors referenced via
  semantic tokens (`primary`, `accent`), never hardcoded hex in JSX.
- Icons: Lucide React, size 20 (nav) / 16 (inline) consistently.
- All user-facing strings in English; no lorem/test data in components.

## Architecture rules
- Never store secrets in code; everything through `config()` + `.env`.
- File uploads pass through `MediaService` (validate → rename UUID →
  store by type/YYYY/MM → generate thumbs job). No direct `Storage::put`
  calls in controllers.
- Feed visibility filtering is centralized in `Post::scopeVisibleTo($user)`
  — every feed/query path uses it.
- Timestamps: Carbon UTC in DB; display localized client-side via
  relative-time helper.

## Git workflow
- Branch per task: `feat/<task-id>-<slug>`, `fix/<slug>`, `chore/<slug>`.
- Commit format: Conventional Commits — `feat(feed): add post composer`.
  Scope = module name. Reference task id in footer when relevant.
- `main` stays deployable; PRs require passing tests (`php artisan test`,
  `npm run build`).
- Update `tasks.id` in the same commit that completes a task.

## Testing
- Feature tests per module (Pest) in `tests/Feature/<Module>`;
  unit tests for services and policies.
- Factories for every model; `RefreshDatabase` in CI, transactions locally.
- Every acceptance criterion in requirement.md §12 maps to at least one
  test or a documented manual check.

## Documentation
- Public services/classes get short docblocks; no noisy comments elsewhere.
- Architectural decisions recorded in `docs/` as ADR-style notes.
