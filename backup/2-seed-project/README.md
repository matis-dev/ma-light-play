# Option 2 — Reproducible Project + Seed Script

Use this option to spin up the full local TYPO3 site from scratch using Docker and the built-in seed script (no SQL dump required). The repository itself is the project source; the seeder lives in `scripts/`.

## Prerequisites

- Docker Engine + Docker Compose v2
- Node.js (v20+) and `pnpm`
- Free local ports `8080` (site) and `8025` (Mailpit)

## How to Run

### Step 1: Clone the project
```bash
git clone https://github.com/matis-dev/ma-light-play.git
cd ma-light-play
```

### Step 2: Configure environment and boot Docker
```bash
cp .env.example .env
docker compose up -d --build
```

### Step 3: Install dependencies and build assets
```bash
docker compose exec -T -u www-data web composer install --no-interaction
pnpm install
pnpm build
```

### Step 4: Seed EN + DE pages, sections, news, and downloads
```bash
bash scripts/seed-typo3.sh
```

*(Optional — fetch live demo photography from `malighting.com` before seeding; otherwise built-in SVG placeholders are used automatically):*
```bash
pnpm demo:scrape
bash scripts/seed-typo3.sh
```

### Step 5: Open the site
- English: `http://localhost:8080/`
- Deutsch: `http://localhost:8080/de/`
- Backend: `http://localhost:8080/typo3` — the seeder creates the admin from `TYPO3_ADMIN_USER` / `TYPO3_ADMIN_PASSWORD` in your `.env`
- Local mail catcher (Support form): `http://localhost:8025/`
