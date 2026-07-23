# ninety-api-php

A PHP SDK / API client for the [Ninety.io](https://www.ninety.io/) public API.

[Ninety.io](https://www.ninety.io/) is a platform for running the Entrepreneurial
Operating System (EOS): Rocks, Level-10 (L10) meetings, Scorecards / Measurables,
Issues (IDS), To-Dos, Milestones, Teams, and the Accountability Chart. This library
wraps the **Ninety Public API (v1)** so you can read and manage that data from PHP.

> **Status:** 🚧 Early scaffolding. The repository is being set up — the client
> implementation is not written yet. Interfaces below describe the target API and
> may change before the first tagged release.

---

## Requirements

- PHP **8.1+**
- ext-json
- A Ninety **Personal Access Token** (see [Authentication](#authentication))

## Installation

```bash
composer require jcolombo/ninety-api-php
```

## Authentication

The Ninety Public API authenticates with a **Personal Access Token** sent as a
Bearer token:

```
Authorization: Bearer <YOUR_PERSONAL_ACCESS_TOKEN>
```

Generate a token in Ninety under
**Settings → Developer Settings** (`https://app.ninety.io/settings/user/developer-settings`).

> **Never commit your token.** Load it from an environment variable or an
> untracked config file. The provided `.gitignore` already excludes `.env` and
> `default.ninety.config.json`.

## Usage

```php
// Target interface (not yet implemented)
use Jcolombo\NinetyApiPhp\Ninety;

$ninety = new Ninety(getenv('NINETY_ACCESS_TOKEN'));

// Fetch the teams the token has access to
$teams = $ninety->teams()->list();

// Query Rocks
$rocks = $ninety->rocks()->query([/* filters */]);
```

## API coverage

Base URL: `https://api.public.ninety.io` · Version: **v1** · Interactive docs:
[api.public.ninety.io/v1/swagger](https://api.public.ninety.io/v1/swagger)

| Resource | Operations |
|----------|-----------|
| **Rocks** | create, get, update, delete, query |
| **Milestones** | create, get, update |
| **Issues** | create, get, update, delete, query |
| **To-Dos** | create, get, update, delete, query |
| **Scorecard / Measurables (KPIs)** | query, create/update score, delete score, create/update note, delete note |
| **Teams** | list |
| **Users** | get by id |

See the [official Swagger reference](https://api.public.ninety.io/v1/swagger) for
request/response schemas and the authoritative endpoint list.

## Development

```bash
composer install
composer test      # runs PHPUnit
```

## Contributing

Issues and pull requests are welcome at
[github.com/jcolombo/ninety-api-php](https://github.com/jcolombo/ninety-api-php).

## License

[MIT](LICENSE) © Joel Colombo

---

*This is an unofficial, community-maintained client and is not affiliated with or
endorsed by Ninety.io. "Ninety", "EOS", "Rock", "Level 10", "IDS", "V/TO", and
related marks belong to their respective owners.*
