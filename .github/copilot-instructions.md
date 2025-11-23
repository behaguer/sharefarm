# ShareFarm Codebase Guide for AI Agents

## Project Architecture

**ShareFarm** is a dual-component project combining a Laravel 12 + Vue 3 + Inertia.js application with a Python stock data management system.

### Laravel Application (`/app/`)
- **Stack**: Laravel 12, Vue 3, Inertia.js, TypeScript, Tailwind CSS v4, Reka UI (shadcn/ui fork)
- **Auth**: Laravel Fortify with 2FA support (configured in `config/fortify.php`)
- **Frontend**: SPA-style with server-side routing via Inertia.js
- **Build**: Vite with Laravel plugin, supports SSR via `npm run build:ssr`

### Python Stock Data System (`/ShareData/`)
- **Purpose**: Fetch, process, and store stock market data (ASX, NZX exchanges)
- **Architecture**: Modular CLI application with MySQL storage
- **Key modules**: `stock_processor.py` (orchestration), `database.py` (MySQL ops), `stock_data.py` (data fetching)

## Development Workflows

### Laravel Application
```bash
# Development with hot reload, queue worker, and PHP server
composer run dev

# Development with SSR support
composer run dev:ssr

# Full project setup from scratch
composer run setup

# Testing with Pest
composer run test
php artisan test
```

### Python Stock System
```bash
# Initialize database schema
python main.py setup

# Process exchange data
python main.py process exchange asx
python main.py process exchange nzx --period 30d

# Process custom tickers
python main.py process ticker AAPL --period 1y
```

## Key Architecture Patterns

### Frontend (Vue 3 + TypeScript)
- **Route Generation**: Uses Laravel Wayfinder for type-safe route helpers (`resources/js/routes/`)
- **Components**: Reka UI components in `resources/js/components/ui/` following shadcn/ui patterns
- **Composables**: Theme management (`useAppearance.ts`), utilities in `resources/js/composables/`
- **Styling**: Tailwind CSS v4 with CSS variables for theming, configured in `components.json`

### Backend (Laravel)
- **Authentication**: Fortify handles registration, login, 2FA, password reset
- **Database**: Uses Laravel migrations, includes 2FA columns in users table
- **Routing**: Split between `web.php` (main routes) and `settings.php` (user settings)
- **Testing**: Pest framework with `RefreshDatabase` trait for feature tests

### File Structure Conventions
- **Vue Pages**: `resources/js/pages/*.vue` (auto-loaded by Inertia)
- **Components**: `resources/js/components/` with UI components in `ui/` subdirectory
- **Types**: TypeScript definitions in `resources/js/types/`
- **Aliases**: `@/` maps to `resources/js/` (configured in `tsconfig.json` and `components.json`)

## Critical Integration Points

### Inertia.js Patterns
- Pages receive props from Laravel controllers, access via `usePage().props`
- Authentication data available globally as `usePage().props.auth`
- Route helpers generated in `resources/js/routes/` for type-safe navigation

### Laravel Fortify Setup
- Home redirect configured to `/dashboard` (see `config/fortify.php`)
- 2FA enabled with confirmation required
- Custom views handled via Inertia pages in `resources/js/pages/auth/`

### Theme System
- Dual localStorage + cookie storage for SSR compatibility
- Automatic system theme detection with media query listeners
- CSS variables defined in `resources/css/app.css` for light/dark mode

## Environment Configuration

### Laravel Environment
- Database configuration in `.env` file
- Fortify features enabled in `config/fortify.php`
- Inertia SSR configuration in `vite.config.ts`

### Python System Configuration
- Database config in `ShareData/config.py` (excluded from Git)
- MySQL connection required for stock data storage
- Logging to both console and `stock_data.log`

## Development Notes

- **Build Tools**: Vite handles frontend builds, supports hot reload and SSR
- **Code Quality**: ESLint + Prettier configured, Laravel Pint for PHP formatting
- **Testing**: Pest framework with custom expectations and helper functions
- **Database**: Uses Laravel's migration system, includes session and cache tables
- **Security**: CSRF protection via Inertia, rate limiting on auth routes

When working on authentication flows, always consider both the Laravel backend (Fortify) and Vue frontend (Inertia pages). For UI components, follow Reka UI patterns and use the established TypeScript composables for consistent functionality.