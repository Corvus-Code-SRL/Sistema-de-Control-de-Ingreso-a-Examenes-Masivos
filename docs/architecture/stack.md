# Stack tecnológico de SCIEM

## Backend

- PHP: 8.0.30
- Laravel Framework: 8.83.29
- Composer: 2.9.6
- Apache HTTP Server: 2.4.62
- PostgreSQL: 15.0
- Redis: 7.4.3
- Eloquent ORM: incluido con Laravel

## Frontend

- Node.js: 22.23.2
- npm: 10.9.8
- React: 18.3.1
- React DOM: 18.3.1
- TypeScript: 5.7.3
- Vite: 6.4.3
- Tailwind CSS: 4.3.3
- @tailwindcss/vite: 4.3.3
- shadcn CLI: 4.21.0

## Instalación de dependencias

Backend:

```bash
cd backend
composer install
```

Frontend:

```bash
cd frontend
npm ci
```

> No utilizar `composer update` ni `npm update`, ni actualizar dependencias, sin coordinación previa con el equipo:
> las versiones están fijadas por compatibilidad con los servidores de la UMSS.

UI base:
- shadcn/ui
- Radix
- Lucide Icons
- Preset Nova
