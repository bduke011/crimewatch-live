import test from 'node:test';
import assert from 'node:assert/strict';
import {existsSync,readFileSync} from 'node:fs';
test('production source remains server-side and native app has dedicated identity',()=>{
 const config=JSON.parse(readFileSync('capacitor.config.json'));
 assert.equal(config.appId,'live.crimewatch.app');assert.equal(config.plugins.CapacitorHttp.enabled,true);assert.equal(config.server?.url,undefined);
 assert.equal(config.android.backgroundColor,'#080e18');assert.equal(config.ios.backgroundColor,'#080e18');
 const gradle=readFileSync('android/app/build.gradle','utf8');assert.match(gradle,/applicationId "live\.crimewatch\.app"/);assert.match(gradle,/CM_KEYSTORE_PATH/);
 const manifest=readFileSync('android/app/src/main/AndroidManifest.xml','utf8');assert.match(manifest,/ACCESS_FINE_LOCATION/);assert.match(manifest,/POST_NOTIFICATIONS/);
 const workflows=readFileSync('codemagic.yaml','utf8');assert.match(workflows,/ios-archive:/);assert.match(workflows,/android-debug:/);assert.match(workflows,/android-release:/);
 const builder=readFileSync('mobile/build.mjs','utf8');assert.match(builder,/html\|css\|js\|svg/);
 const privacy=readFileSync('ios/App/App/PrivacyInfo.xcprivacy','utf8');assert.match(privacy,/CA92\.1/);
 const project=readFileSync('ios/App/App.xcodeproj/project.pbxproj','utf8');assert.match(project,/PrivacyInfo\.xcprivacy in Resources/);
 assert.ok(existsSync('ios/App/App/Assets.xcassets/AppIcon.appiconset/AppIcon-512@2x.png'));
});
