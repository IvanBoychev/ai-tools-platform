# Security policy

## Supported versions

This is a learning project built day by day. Only the **latest state of the `main` branch** (and its newest `day-N` tag) is supported; fixes are made on `main`, not backported to older tags.

| Version | Supported |
|---|---|
| `main` (latest) | yes |
| older `day-N` tags | no |

## Reporting a vulnerability

**Please do not open a public issue, pull request or discussion for a security problem.**

Report it privately with GitHub's private vulnerability reporting:

1. Open the repository on GitHub → the **Security** tab → **Advisories** → **Report a vulnerability**.
2. Describe the problem. Helpful details:
   - what is affected (route, page, file) and which commit or tag you tested;
   - the steps to reproduce, with the role you were logged in as;
   - what an attacker gains (read, change or delete data, take over an account, bypass 2FA, run script in another user's browser);
   - a proof of concept if you have one (a request or a short script is enough).

This is a small project maintained by one developer, so replies are **best effort** and there is no guaranteed response time. The intent is to fix a valid report on `main` with a regression test, and to credit you in the advisory unless you prefer to stay anonymous.

Please give a reasonable time to fix the problem before you disclose it publicly, and do not access, change or delete data that is not yours while testing (run the app locally with the seeded data instead).

## In scope

- The Laravel API (`backend/`): authentication and sessions (Sanctum cookie session, Fortify), two-factor authentication, authorization (policies, the owner-only admin API), the visibility rule (a tool you may not see must be a 404), validation and file uploads, rate limits, the audit log.
- The Next.js frontend (`frontend/`): cross-site scripting (comments are plain text, tools' Markdown is rendered without raw HTML), leaking of data that the API did not send to that user, client-side decisions that bypass the API's checks.
- The configuration in this repository that a deployment would reuse: CORS, cookie and CSRF settings, the Nginx configuration.
- Mistakes in the documentation that would lead a user to an insecure setup ([`docs/production.md`](docs/production.md)).

## Out of scope

- **The seeded development accounts, their public password, and the owner's public two-factor key** (`AITOOLSDEVOWNER2`). They are documented on purpose, exist only in the `local` and `testing` environments (the seeders refuse to run elsewhere) and protect nothing.
- The Docker setup as a **production** setup: it is a development environment (dev servers, source mounted into the containers, the database port published on the host). Known gaps and what to change are listed in [`docs/production.md`](docs/production.md).
- Denial of service by sheer traffic volume, and the absence of a feature that is already listed as a known gap or in the backlog ([`docs/decisions.md`](docs/decisions.md)), unless you can show a concrete exploit.
- Vulnerabilities in third-party software (Laravel, Next.js, Docker images, npm and Composer packages) that are fixed upstream; report those to their maintainers. Dependabot proposes updates here.
- Findings that need physical access to a machine, a compromised developer machine, or a browser extension that already reads the page.
- Social engineering and attacks on GitHub or other services this project uses.

## More

How authentication and 2FA work: [`docs/architecture/auth.md`](docs/architecture/auth.md). What the project already does about security (limits, audit log, visibility): the *Security* section of the [README](README.md#security).
