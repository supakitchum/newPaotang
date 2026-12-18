"""Prepare Runner build inputs without editing Flutter's generated plugin sources."""
import os
from pathlib import Path
import plistlib
import re


def prepare_registrant(source, lifestyle):
    # passkeys_darwin supports deployment on 15 but annotates its class as iOS 16+.
    pattern = r'^  (\[PasskeysPlugin registerWithRegistrar:.*?\];)$'
    source, count = re.subn(
        pattern, r'  if (@available(iOS 16.0, *)) {\n    \1\n  }',
        source, flags=re.MULTILINE,
    )
    if count != 1:
        raise ValueError("Check passkeys_darwin registration after updating Flutter")
    if lifestyle:
        for plugin in ("FLTFirebaseCorePlugin", "FLTFirebaseMessagingPlugin", "FlutterLocalNotificationsPlugin"):
            source = re.sub(r'^  \[' + plugin + r' registerWithRegistrar:.*?\];\n',
                            '', source, flags=re.MULTILINE)
        if re.search(r'\[\w*(?:Firebase|Notifications)\w* registerWithRegistrar:', source):
            raise ValueError("Unexpected notification plugin in Siamblend")
    return source


def prepare(root, output, bundle):
    lifestyle = bundle in ("com.siamblend", "com.siamblend.capture")
    runner = root / "Runner"
    info = plistlib.loads((runner / "Info.plist").read_bytes())
    privacy = plistlib.loads((runner / "PrivacyInfo.xcprivacy").read_bytes())
    source = prepare_registrant((runner / "GeneratedPluginRegistrant.m").read_text(), lifestyle)
    if lifestyle:
        info.pop("NSLocationWhenInUseUsageDescription", None)
        info.pop("UIBackgroundModes", None)
        info["FirebaseMessagingAutoInitEnabled"] = False
        info["FirebaseAppDelegateProxyEnabled"] = False
        excluded = {"PurchaseHistory", "PaymentInfo", "OtherFinancialInfo"}
        privacy["NSPrivacyCollectedDataTypes"] = [
            row for row in privacy["NSPrivacyCollectedDataTypes"]
            if row["NSPrivacyCollectedDataType"] not in {
                "NSPrivacyCollectedDataType" + name for name in excluded
            }
        ]
    output.mkdir(parents=True, exist_ok=True)
    (output / "Runner-Info.plist").write_bytes(plistlib.dumps(info))
    (output / "PrivacyInfo.xcprivacy").write_bytes(plistlib.dumps(privacy))
    (output / "RunnerPluginRegistrant.m").write_text(source)


if __name__ == "__main__":
    prepare(Path(os.environ["PROJECT_DIR"]), Path(os.environ["DERIVED_FILE_DIR"]),
            os.environ["PRODUCT_BUNDLE_IDENTIFIER"])
