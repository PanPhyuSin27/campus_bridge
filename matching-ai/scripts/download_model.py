"""Prepare the pinned model in the disk-backed cache and verify inference."""

import argparse

from app.config import Settings
from app.services.model_loader import MODEL, ModelFilesError, load_model


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--offline", action="store_true", help="Verify only the cached files and inference.")
    args = parser.parse_args()
    try:
        load_model(Settings.from_env().threads, download=not args.offline)
    except (ModelFilesError, ValueError) as exc:
        raise SystemExit(str(exc)) from None
    except Exception as exc:
        raise SystemExit(f"Model setup could not start the CPU runtime ({type(exc).__name__}).") from None
    print(f"Verified {MODEL.model} at {MODEL.revision}, using {MODEL.artifact}.")


if __name__ == "__main__":
    main()
