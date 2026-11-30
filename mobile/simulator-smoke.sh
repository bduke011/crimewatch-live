#!/bin/bash
set -euo pipefail
mkdir -p build
xcodebuild -project ios/App/App.xcodeproj -scheme App -configuration Debug -sdk iphonesimulator -destination 'generic/platform=iOS Simulator' -derivedDataPath build/simulator CODE_SIGNING_ALLOWED=YES CODE_SIGN_IDENTITY=- CODE_SIGN_STYLE=Manual DEVELOPMENT_TEAM=4C8AUSK829 CODE_SIGN_ENTITLEMENTS="$PWD/mobile/simulator.entitlements" build > build/simulator-compile.log 2>&1
DEVICE_ID=$(xcrun simctl list devices available -j | python3 -c 'import json,sys; d=json.load(sys.stdin); print(next(x["udid"] for group in d["devices"].values() for x in group if x["name"].startswith("iPhone")))')
cleanup() {
  xcrun simctl terminate "$DEVICE_ID" live.crimewatch.app >/dev/null 2>&1 || true
  xcrun simctl shutdown "$DEVICE_ID" >/dev/null 2>&1 || true
}
trap cleanup EXIT
xcrun simctl boot "$DEVICE_ID"
xcrun simctl bootstatus "$DEVICE_ID" -b
xcrun simctl install "$DEVICE_ID" build/simulator/Build/Products/Debug-iphonesimulator/App.app
xcrun simctl status_bar "$DEVICE_ID" override --time 9:41 --batteryState charged --batteryLevel 100
DATA_DIR=$(xcrun simctl get_app_container "$DEVICE_ID" live.crimewatch.app data)
RESULT="$DATA_DIR/tmp/crimewatch-ci-storage-result"
rm -f "$RESULT"
SIMCTL_CHILD_CRIMEWATCH_CI_SMOKE=1 xcrun simctl launch "$DEVICE_ID" live.crimewatch.app --member-self-test
for attempt in $(seq 1 30); do
  [ ! -f "$RESULT" ] || break
  sleep 2
done
xcrun simctl spawn "$DEVICE_ID" log show --style compact --info --last 2m --predicate 'process == "App"' > build/simulator-runtime.log 2>&1 || true
xcrun simctl io "$DEVICE_ID" screenshot build/iphone-launch.png
if [ ! -f "$RESULT" ]; then
  echo "CrimeWatch secure storage smoke did not produce a fresh simulator result" >&2
  exit 1
fi
if [ "$(cat "$RESULT")" != PASS ]; then
  echo "CrimeWatch secure storage smoke reported: $(cat "$RESULT")" >&2
  exit 1
fi
echo "CrimeWatch secure storage smoke PASS"
