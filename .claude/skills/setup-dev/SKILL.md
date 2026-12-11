---
name: setup-dev
description: Set up and start the jolo-market development stack from scratch on this machine (prerequisites, env files, Docker stack, migrations, dummy data, optional integrations) and leave it running and verified. Steps that need sudo go into a script the user runs, after which the setup continues. Use when the user asks to set up, install, start or run the project locally ("levanta el proyecto", "monta el entorno de desarrollo", "arráncalo desde cero", "/setup-dev").
---

# Set up the development stack

Take this clone from nothing to a running, verified **development** stack (`compose.yaml`) with the dummy data loaded, and optionally the integrations the user wants. Talk to the user in their language; anything written to the repository is in English.

Follow [AGENTS.md](../../../AGENTS.md) and the product decision **PD-222** in [`docs/architecture.md`](../../../docs/architecture.md#product-decisions). The README sections [Getting started](../../../README.md#getting-started-development), [Development data](../../../README.md#development-data), [Receipt reading with a local AI](../../../README.md#receipt-reading-with-a-local-ai-optional) and [Suggestions](../../../README.md#suggestions-optional) are the source of truth: if they disagree with this skill, follow the README and tell the user.

## Rules

- **Development stack only.** If the root `.env` has an uncommented `COMPOSE_FILE` line that lists `compose.prod.yaml`, stop: this machine is set up for production. Tell the user and do nothing else.
- **Never destroy state.** Never run `docker compose down -v`, `app:dev:seed --reset`, any `app:dev:*:reset`, `docker volume rm` or `docker system prune`, and never overwrite or delete `.env`, `backend/.env.local` or `backend/.env.dev.local`, unless the user asks for it in this conversation. Every step below is safe to repeat; prefer repeating a step over cleaning up.
- **No sudo by the agent.** Anything that needs root (installing packages, starting the Docker service, adding the user to the `docker` group, fixing root-owned files) goes into a script the user runs (section 3). Never ask for the user's password.
- **Secrets never pass through the conversation.** Tokens and API keys are pasted by the user into `backend/.env.local`. Never ask for them in the chat, and never print, `cat` or `grep` their values: check only that they are set (section 6).
- **Supported OS for installing prerequisites: Ubuntu and Debian** (and derivatives whose `/etc/os-release` `ID_LIKE` contains `ubuntu` or `debian`). On any other system, do not write an install script: list what is missing, point at the README requirements, and wait until the user says it is installed.
- **Ask before assuming** (AGENTS.md §1): one question at a time, with a recommended option, whenever something below does not say what to do.

## 1. Check the machine (read only)

Run these checks and build a list of what is missing. Do not change anything yet.

| Check | Command | Needed |
| --- | --- | --- |
| OS | `cat /etc/os-release` | `ID`, `ID_LIKE`, `VERSION_CODENAME`, `UBUNTU_CODENAME` for the script |
| Not production | `grep -E '^[[:space:]]*COMPOSE_FILE=' .env` (when `.env` exists) | must not list `compose.prod.yaml` |
| Tools | `command -v git make curl` | all three |
| Docker CLI | `docker --version` | present |
| Compose v2 | `docker compose version` | present (the old `docker-compose` v1 does not count) |
| Docker daemon | `docker info --format '{{.ServerVersion}}'` | answers |
| Docker access | the output of `docker info` | no `permission denied` |
| `docker` group | `id -nG`, `getent group docker` | see below |
| Port | `HTTP_PORT` of `.env` (default `8080`); `ss -ltnH "sport = :<port>"` | free, or already used by this project's nginx (`docker compose ps nginx`) |
| Node (optional) | `command -v npm` | not required; see section 4 |

Reading the Docker results:

- `docker` missing → install Docker Engine (script).
- `docker` present but `docker compose version` fails → install the Compose v2 plugin (script). If Docker came from the distribution (`dpkg -s docker.io` succeeds), ask the user whether to add the distribution's Compose v2 package (Ubuntu: `docker-compose-v2`) or to switch to Docker's own repository (which removes `docker.io`); recommend the first, which changes less.
- Daemon not answering and not a permission problem → start and enable the service (script): `systemctl enable --now docker`.
- `permission denied` and the user is **not** in `getent group docker` → add them (script): `usermod -aG docker <user>`.
- `permission denied` and the user **is** in `getent group docker` but not in `id -nG` → the group is not active in this session yet. Run every Docker command, `make` included, through `sg docker -c '<command>'` for the rest of the setup, and tell the user that a new login (or a reboot) makes it permanent. If `sg` does not work either, ask the user to log out and in and to restart the assistant, and stop.

If nothing is missing, go to section 4.

## 2. Tell the user what is missing

Show a short list of what is missing and what you will do about each item: what goes into the script (needs root) and what you will do yourself afterwards. Then write the script.

## 3. Prerequisite script (only when something needs root)

The script is **generated for this machine**, with only the steps it needs. It is never committed: write it to a new directory **outside the repository** (your scratchpad directory when you have one, otherwise `mktemp -d`), and call it `install-prerequisites.sh`. Its log and status files go to the same directory.

Requirements:

- Bash with `set -euo pipefail`. It refuses to run without root (`[[ $EUID -eq 0 ]]`) and tells the user to use `sudo`.
- It checks `/etc/os-release` again and refuses anything that is not Ubuntu or Debian (or `ID_LIKE` of them).
- It contains **only the missing steps**, and each step is idempotent: it checks first and skips what is already done, so the user can run it again after a failure.
- It writes everything it prints to `<dir>/install-prerequisites.log` and, when it ends, one line to `<dir>/install-prerequisites.status`: `ok`, or `failed <step> (exit <code>)`. The status is written by an `EXIT` trap, so a failure in any step is recorded.
- The user to add to the `docker` group is the one who ran `sudo`: `${SUDO_USER:?run it with sudo}`.
- Docker Engine and the Compose plugin come from **Docker's official apt repository**, as in Docker's install guide for Ubuntu/Debian (`https://download.docker.com/linux/<ubuntu|debian>`, keyring in `/etc/apt/keyrings/docker.asc`, codename from `UBUNTU_CODENAME` or `VERSION_CODENAME`), packages `docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin`. Derivatives use the repository of the distribution in their `ID_LIKE` (Ubuntu first).
- Plain tools (`git`, `make`, `curl`, `ca-certificates`) come from `apt-get install -y`.
- It never removes packages unless the user agreed to it in section 1.

Skeleton (fill in only the steps needed):

```bash
#!/usr/bin/env bash
# Generated by the setup-dev skill of jolo-market for this machine. Run it with: sudo bash <path>
set -euo pipefail

dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
log="$dir/install-prerequisites.log"
status_file="$dir/install-prerequisites.status"
step="start"

exec > >(tee -a "$log") 2>&1
trap 'code=$?; if [[ $code -eq 0 ]]; then echo ok > "$status_file"; else echo "failed $step (exit $code)" > "$status_file"; fi' EXIT

[[ $EUID -eq 0 ]] || { echo "Run it with sudo: sudo bash $0" >&2; exit 1; }
target_user=${SUDO_USER:?run it with sudo from your own user}

. /etc/os-release
case " ${ID} ${ID_LIKE:-} " in
    *" ubuntu "*) distro=ubuntu; codename=${UBUNTU_CODENAME:-$VERSION_CODENAME} ;;
    *" debian "*) distro=debian; codename=$VERSION_CODENAME ;;
    *) echo "Only Ubuntu and Debian are supported." >&2; exit 1 ;;
esac

step="base tools"
# apt-get update && apt-get install -y ca-certificates curl git make

step="docker repository"
# install -m 0755 -d /etc/apt/keyrings; curl -fsSL "https://download.docker.com/linux/$distro/gpg" -o /etc/apt/keyrings/docker.asc ...

step="docker engine"
# apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

step="docker service"
# systemctl enable --now docker

step="docker group"
# id -nG "$target_user" | grep -qw docker || usermod -aG docker "$target_user"

step="done"
echo "Prerequisites installed. Go back to the assistant and say it is done."
```

Then:

1. Show the user the whole script and explain each step in one line.
2. Give them the exact command to run **in their own terminal**: `sudo bash <absolute path>/install-prerequisites.sh`.
3. Ask them to reply when it has finished (for example "listo"), and stop until they do.
4. When they reply, read `install-prerequisites.status` and the end of `install-prerequisites.log`.
   - No status file: the script did not run or was interrupted; ask the user what happened.
   - `failed <step>`: read the log, explain the cause, fix the script (or ask the user when the fix is a choice), and repeat from step 1 of this list.
   - `ok`: run section 1 again. It must find nothing missing (a `docker` group that is not active yet is handled with `sg`, as said there). Then continue.

## 4. Prepare the clone

1. **Root `.env`.** When it is missing, copy `.env.example` to `.env` and set `UID` and `GID` to `id -u` and `id -g`. When it exists, leave it alone, but if its `UID`/`GID` differ from `id -u`/`id -g`, tell the user (files written by the php container would belong to another user) and ask whether to change them. The `change-me` MySQL passwords are fine for a local development stack.
2. **Port.** If `HTTP_PORT` is taken by something that is not this project's nginx, ask the user whether to use another port (recommend the next free one from 8081 up, and change `HTTP_PORT` in `.env`) or to free it themselves.
3. **`frontend/node_modules`.** When `npm` is not installed, create the empty directory `frontend/node_modules` as the current user before the first start. Otherwise Docker creates it as root (it is the mount point of the frontend container's volume) and a later `npm ci` on the host fails with `EACCES`. If it already exists and belongs to root (`stat -c %U frontend/node_modules`), do not stop: it does not affect the stack. Tell the user and offer the fix as a one-line command they run themselves: `sudo chown -R "$(id -u):$(id -g)" frontend/node_modules`.

## 5. Start the stack and load the data

Run each step and check it before the next one. The first build downloads images and dependencies and can take several minutes: give the commands a long timeout or run them in the background and wait for them.

1. `make init`. It creates whatever env file is missing, installs the frontend dependencies on the host when Node is there, builds and starts the stack (`--wait` waits for the health checks), installs the backend dependencies and applies the migrations. It is safe to run again.
2. `docker compose exec php bin/console app:dev:seed`: the users `admin` and `usuario` and the dummy catalog of the three chains with 180 days of history. It needs no internet and adds only what is missing.
3. Verify:
   - `docker compose ps`: every service is running (and `healthy` where it has a health check).
   - `curl -fsS http://localhost:<HTTP_PORT>/api/health` answers `{"status":"ok"}`.
   - `curl -fsS -o /dev/null -w '%{http_code}' http://localhost:<HTTP_PORT>/` answers `200` (the SPA through nginx and Vite).
   - `docker compose exec php bin/console app:dev:totp admin` prints a code.

When a step fails, read the logs of the failing service (`docker compose logs --tail=100 <service>`), explain the cause, and fix it with the smallest safe change. If the fix needs root, go back to section 3 with a script for just that fix. If it needs a destructive step (for example a stale `mysql-data` volume without the test database, which the README fixes with `docker compose down -v`), explain what would be lost and ask first.

## 6. Optional integrations

Ask the user which of these to configure now, with `AskUserQuestion` (several may be chosen; recommend **none**: the app works fully without them):

| Integration | Variables (in `backend/.env.local`) | Non-secret values to ask | Secret, pasted by the user |
| --- | --- | --- | --- |
| Receipt reading with a local vision AI | `RECEIPT_AI_BASE_URL`, `RECEIPT_AI_MODEL`, `RECEIPT_AI_API_KEY`, optional `RECEIPT_AI_TIMEOUT_SECONDS` | base URL (Ollama on this host: `http://host.docker.internal:11434/v1`), model | `RECEIPT_AI_API_KEY`, only if the server needs one |
| Suggestions to GitHub issues | `SUGGESTIONS_GITHUB_TOKEN`, `SUGGESTIONS_GITHUB_REPOSITORY` | repository `owner/name` | `SUGGESTIONS_GITHUB_TOKEN` |
| Voice notes (needs suggestions) | `TRANSCRIPTION_AI_BASE_URL`, `TRANSCRIPTION_AI_MODEL`, `TRANSCRIPTION_AI_API_KEY`, optional `TRANSCRIPTION_AI_TIMEOUT_SECONDS` | base URL, model (for example `whisper-1`) | `TRANSCRIPTION_AI_API_KEY`, if needed |
| Issue rewriting by an AI (needs suggestions) | `ISSUE_AI_BASE_URL`, `ISSUE_AI_MODEL`, `ISSUE_AI_API_KEY`, optional `ISSUE_AI_TIMEOUT_SECONDS` | base URL, model | `ISSUE_AI_API_KEY`, if needed |

For each chosen integration:

1. Tell the user what it needs and its privacy note from the README (receipt photos, suggestion text and audio go to the configured URL; the token gets **Issues: Read and write** on one repository only; the repository needs the labels `enhancement`, `change`, `bug` and `suggestion`).
2. Ask the non-secret values in the chat.
3. Append the variables to `backend/.env.local` (create it if missing), under a comment naming the integration. Never touch lines that are already there: if a variable is already set, tell the user and ask whether to keep it. Write the non-secret values, and every secret as an empty assignment (`SUGGESTIONS_GITHUB_TOKEN=`) with a comment saying the user pastes it.
4. Ask the user to open `backend/.env.local`, paste each secret after its `=` and reply when done. Stop until they do.
5. Check each secret only for presence, never its value: `grep -cE '^SUGGESTIONS_GITHUB_TOKEN=.+' backend/.env.local` must print `1`. If not, tell the user which one is still empty.
6. When a base URL points at this host (`host.docker.internal`), check that something answers there from the host (`curl -fsS -o /dev/null -w '%{http_code}' http://localhost:<port>/v1/models`) and warn the user if it does not; do not install or start AI servers for them.

After the last one, restart what reads them: `docker compose restart php worker`, and check `/api/health` again.

## 7. Report

Finish with a short summary in the user's language:

- The URL: `http://localhost:<HTTP_PORT>`.
- Login: `admin` (admin) or `usuario` (user), password `Dev-password-1`; the current TOTP code with `docker compose exec php bin/console app:dev:totp admin`. These credentials are public and for development only.
- What was installed (and by whom), what was configured, and what is still pending (for example a new login to make the `docker` group permanent, a root-owned `frontend/node_modules`, Node not installed so `make check-frontend` will not run on the host).
- The everyday commands: `make start`, `make stop`, `make logs`, `make migrate` after pulling, and `make` to list the rest.
