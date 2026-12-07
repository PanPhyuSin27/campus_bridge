import subprocess
import sys
import unittest
from importlib.metadata import PackageNotFoundError
from pathlib import Path
from unittest.mock import patch

from app.services.model_loader import ModelFilesError, load_model


class LaunchTests(unittest.TestCase):
    def test_launcher_prints_setup_hint_when_dependencies_are_missing(self):
        service_dir = Path(__file__).resolve().parents[1]
        process = subprocess.run(
            [sys.executable, "-S", "-m", "app"], cwd=service_dir,
            capture_output=True, text=True, timeout=10,
        )
        self.assertEqual(process.returncode, 1)
        self.assertIn("dependencies could not be loaded", process.stderr)
        self.assertIn("scripts/setup-ai.sh", process.stderr)
        self.assertIn("scripts\\setup-ai.bat", process.stderr)
        self.assertNotIn("Traceback", process.stderr)

    def test_model_loader_reports_missing_onnxruntime_before_reading_weights(self):
        with patch("importlib.metadata.version", side_effect=PackageNotFoundError), patch(
            "app.services.model_loader.verified_file",
        ) as read_weights:
            with self.assertRaisesRegex(ModelFilesError, "ONNX Runtime is missing.*setup script"):
                load_model(2)
        read_weights.assert_not_called()
