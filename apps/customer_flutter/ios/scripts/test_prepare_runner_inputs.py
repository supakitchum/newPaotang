"""Run with python3 -B -m unittest discover -s ios/scripts."""
from pathlib import Path
import plistlib
from tempfile import TemporaryDirectory
import unittest

from prepare_runner_inputs import prepare, prepare_registrant


class RunnerInputTest(unittest.TestCase):
    def setUp(self):
        tmp = TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        runner = self.root / "Runner"
        runner.mkdir()
        for filename in ["Info.plist", "PrivacyInfo.xcprivacy"]:
            (runner / filename).write_bytes(
                (Path(__file__).parents[1] / "Runner" / filename).read_bytes()
            )
        plugins = [
            "FLTFirebaseCorePlugin", "FLTFirebaseMessagingPlugin",
            "FlutterLocalNotificationsPlugin", "PasskeysPlugin", "FLTImagePickerPlugin",
        ]
        self.source = "".join(
            f'  [{p} registerWithRegistrar:[registry registrarForPlugin:@"{p}"]];\n'
            for p in plugins
        )
        (runner / "GeneratedPluginRegistrant.m").write_text(self.source)

    def test_store_and_other_brand_share_sources_but_keep_separate_capabilities(self):
        output = self.root / "DerivedSources"
        for bundle in ("com.siamblend", "com.siamblend.capture", "com.partner.customer"):
            with self.subTest(bundle=bundle):
                prepare(self.root, output, bundle)
                info = plistlib.loads((output / "Runner-Info.plist").read_bytes())
                privacy = plistlib.loads((output / "PrivacyInfo.xcprivacy").read_bytes())
                categories = {r["NSPrivacyCollectedDataType"] for r in privacy["NSPrivacyCollectedDataTypes"]}
                source = (output / "RunnerPluginRegistrant.m").read_text()
                self.assertIn("if (@available(iOS 16.0, *)) {\n    [PasskeysPlugin", source)
                self.assertIn("[FLTImagePickerPlugin", source)
                self.assertIn("NSPrivacyCollectedDataTypePhotosorVideos", categories)
                self.assertIn("NSPrivacyCollectedDataTypeOtherUserContent", categories)
                store = bundle != "com.partner.customer"
                self.assertNotIn("NSLocationWhenInUseUsageDescription", info)
                self.assertEqual("remote-notification" in info.get("UIBackgroundModes", []), not store)
                self.assertEqual(info.get("FirebaseMessagingAutoInitEnabled", True), not store)
                self.assertEqual("Firebase" in source, not store)
                self.assertEqual("FlutterLocalNotificationsPlugin" in source, not store)
                for kind in ("OtherFinancialInfo", "PurchaseHistory"):
                    self.assertEqual("NSPrivacyCollectedDataType" + kind in categories, not store)
        self.assertEqual((self.root / "Runner/GeneratedPluginRegistrant.m").read_text(), self.source)

    def test_incompatible_registrant_stops_build(self):
        with self.assertRaises(ValueError):
            prepare_registrant(self.source.replace("PasskeysPlugin", "NewPasskeysPlugin"), True)
