# Publishing the Android app (Play Store)

Test APKs are signed with Flutter's debug key. For the Play Store, sign with
your own key, created once and kept safe (losing it means you cannot update
the app):

```bash
keytool -genkey -v -keystore ~/smart-furniture-upload.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload
```

Then create `mobile/android/key.properties` (ignored by git, never share it):

```properties
storeFile=/home/you/smart-furniture-upload.jks
storePassword=...
keyAlias=upload
keyPassword=...
```

Build the bundle for the Play Console, with the server address built in
(the server can still be changed from the login screen):

```bash
cd mobile
flutter build appbundle --release --dart-define=API_HOST=https://api.your-domain.dz
```

Upload `build/app/outputs/bundle/release/app-release.aab`. Before publishing:
serve the API over HTTPS on a domain, change the application id
(`dz.smartfurniture.smart_furniture` in `android/app/build.gradle.kts`) if you
want another one, and raise `version:` in `pubspec.yaml` for every update.
