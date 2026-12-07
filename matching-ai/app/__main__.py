import sys


def run() -> None:
    setup_hint = "Run scripts/setup-ai.sh on Ubuntu or scripts\\setup-ai.bat on Windows."
    if sys.version_info[:2] != (3, 12):
        raise SystemExit(f"The AI service requires Python 3.12. {setup_hint}")

    try:
        from .main import main

        main()
    except ImportError:
        raise SystemExit(f"The AI service dependencies could not be loaded. {setup_hint}") from None


if __name__ == "__main__":
    run()
