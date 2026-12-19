const fs = require("node:fs");
const path = require("node:path");
const {
  withAndroidManifest,
  withAppBuildGradle,
  withDangerousMod,
  withMainApplication,
} = require("@expo/config-plugins");

function withXlinkApkUpdater(config) {
  config = withAndroidManifest(config, (mod) => {
    const manifest = mod.modResults.manifest;
    const permissions = manifest["uses-permission"] ?? [];
    const permission = "android.permission.REQUEST_INSTALL_PACKAGES";

    if (!permissions.some((item) => item.$?.["android:name"] === permission)) {
      permissions.push({ $: { "android:name": permission } });
    }
    manifest["uses-permission"] = permissions;

    const features = manifest["uses-feature"] ?? [];
    for (const featureName of [
      "android.hardware.camera",
      "android.hardware.camera.autofocus",
    ]) {
      const feature = features.find((item) => item.$?.["android:name"] === featureName);
      if (feature) {
        feature.$["android:required"] = "false";
      } else {
        features.push({
          $: {
            "android:name": featureName,
            "android:required": "false",
          },
        });
      }
    }
    manifest["uses-feature"] = features;

    const application = manifest.application?.[0];
    if (!application) {
      throw new Error("X-Link APK updater: Android application node is missing.");
    }

    application.provider ??= [];
    const authority = "${applicationId}.xlink-apk-updater.fileprovider";
    if (!application.provider.some((item) => item.$?.["android:authorities"] === authority)) {
      application.provider.push({
        $: {
          "android:name": "androidx.core.content.FileProvider",
          "android:authorities": authority,
          "android:exported": "false",
          "android:grantUriPermissions": "true",
        },
        "meta-data": [{
          $: {
            "android:name": "android.support.FILE_PROVIDER_PATHS",
            "android:resource": "@xml/xlink_apk_updater_paths",
          },
        }],
      });
    }

    return mod;
  });

  config = withMainApplication(config, (mod) => {
    const marker = "PackageList(this).packages.apply {";
    const registration = "add(XLinkApkUpdaterPackage())";

    if (!mod.modResults.contents.includes(registration)) {
      if (!mod.modResults.contents.includes(marker)) {
        throw new Error("X-Link APK updater: MainApplication package registration point was not found.");
      }
      mod.modResults.contents = mod.modResults.contents.replace(
        marker,
        marker + "\n          " + registration,
      );
    }

    return mod;
  });

  config = withAppBuildGradle(config, (mod) => {
    let contents = mod.modResults.contents;

    const signingConfigsMarker = `            keyPassword 'android'
        }
    }
    buildTypes {`;
    const signingConfigsReplacement = `            keyPassword 'android'
        }
        release {
            // EAS injects the remote keystore settings during the build.
        }
    }
    buildTypes {`;

    if (!contents.includes('release {\n            // EAS injects the remote keystore settings during the build.')) {
      if (!contents.includes(signingConfigsMarker)) {
        throw new Error("X-Link APK updater: Android release signing configuration point was not found.");
      }
      contents = contents.replace(signingConfigsMarker, signingConfigsReplacement);
    }

    const releaseSigningMarker = `            // Caution! In production, you need to generate your own keystore file.
            // see https://reactnative.dev/docs/signed-apk-android.
            signingConfig signingConfigs.debug`;
    if (contents.includes(releaseSigningMarker)) {
      contents = contents.replace(
        releaseSigningMarker,
        `            // Production updates must use the same release certificate.
            signingConfig signingConfigs.release`,
      );
    } else if (!contents.includes('signingConfig signingConfigs.release')) {
      throw new Error("X-Link APK updater: Android release build signing point was not found.");
    }

    mod.modResults.contents = contents;
    return mod;
  });

  config = withDangerousMod(config, [
    "android",
    async (mod) => {
      const projectRoot = mod.modRequest.projectRoot;
      const androidRoot = mod.modRequest.platformProjectRoot;
      const sourceRoot = path.join(projectRoot, "plugins", "android");
      const packageRoot = path.join(androidRoot, "app", "src", "main", "java", "bd", "xlink", "billing");
      const resourceRoot = path.join(androidRoot, "app", "src", "main", "res", "xml");

      fs.mkdirSync(packageRoot, { recursive: true });
      fs.mkdirSync(resourceRoot, { recursive: true });
      for (const file of ["XLinkApkUpdaterModule.kt", "XLinkApkUpdaterPackage.kt"]) {
        fs.copyFileSync(path.join(sourceRoot, file), path.join(packageRoot, file));
      }
      fs.copyFileSync(
        path.join(sourceRoot, "xlink_apk_updater_paths.xml"),
        path.join(resourceRoot, "xlink_apk_updater_paths.xml"),
      );

      const baseStylesPath = path.join(androidRoot, "app", "src", "main", "res", "values", "styles.xml");
      if (fs.existsSync(baseStylesPath)) {
        const baseStyles = fs.readFileSync(baseStylesPath, "utf8");
        const baseStylesWithoutApi33 = baseStyles.replace(
          /^[ \t]*<item name="android:windowSplashScreenBehavior">icon_preferred<\/item>\r?\n/m,
          "",
        );
        if (baseStylesWithoutApi33 !== baseStyles) {
          fs.writeFileSync(baseStylesPath, baseStylesWithoutApi33);
          const api33ResourceRoot = path.join(androidRoot, "app", "src", "main", "res", "values-v33");
          fs.mkdirSync(api33ResourceRoot, { recursive: true });
          fs.writeFileSync(
            path.join(api33ResourceRoot, "styles.xml"),
            "<resources>\n" +
              "  <style name=\"Theme.App.SplashScreen\" parent=\"Theme.SplashScreen\">\n" +
              "    <item name=\"windowSplashScreenBackground\">@color/splashscreen_background</item>\n" +
              "    <item name=\"windowSplashScreenAnimatedIcon\">@drawable/splashscreen_logo</item>\n" +
              "    <item name=\"postSplashScreenTheme\">@style/AppTheme</item>\n" +
              "    <item name=\"android:windowSplashScreenBehavior\">icon_preferred</item>\n" +
              "  </style>\n" +
              "</resources>\n",
          );
        }
      }

      return mod;
    },
  ]);

  return config;
}

module.exports = withXlinkApkUpdater;
