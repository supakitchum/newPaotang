import 'package:flutter/foundation.dart';

import 'siamblend_play_test.dart' show runStoreChecks;

// Separate test isolate, like a fresh app launch with an immutable bundle ID.
void main() => runStoreChecks(TargetPlatform.iOS);
