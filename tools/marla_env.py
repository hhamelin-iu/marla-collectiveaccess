"""
Shared local settings for the MARLA tools.

Secrets are never stored in this repository. CA_DB_PASSWORD is read from the
environment, or from collectiveaccess/.env (gitignored; copy .env.example).
"""
import os

ENV_FILE = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), ".env")


def _from_env_file(name):
    try:
        with open(ENV_FILE, encoding="utf-8") as f:
            for line in f:
                line = line.strip()
                if line.startswith(name + "="):
                    return line.split("=", 1)[1].strip().strip("'\"")
    except OSError:
        pass
    return None


def db_password():
    value = os.environ.get("CA_DB_PASSWORD") or _from_env_file("CA_DB_PASSWORD")
    if not value:
        raise SystemExit("CA_DB_PASSWORD is not set. Copy .env.example to .env in collectiveaccess/ and fill it in.")
    return value
