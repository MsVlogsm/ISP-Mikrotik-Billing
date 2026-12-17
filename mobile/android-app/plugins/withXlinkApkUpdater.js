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

    const signingVariables = [
      'XLINK_BILLING_KEYSTORE_PATH',
      'XLINK_BILLING_KEYSTORE_PASSWORD',
      'XLINK_BILLING_KEY_ALIAS',
      'XLINK_BILLING_KEY_PASSWORD',
    ];
    const signingValues = signingVariables.map((name) => process.env[name]);
    const hasAnyReleaseSigning = signingValues.some(Boolean);
    const hasCompleteReleaseSigning = signingValues.every(Boolean);

    if (hasAnyReleaseSigning && !hasCompleteReleaseSigning) {
      throw new Error("X-Link APK updater: Android release signing environment is incomplete.");
    }
    if (process.env.EAS_BUILD_PROFILE === 'production' && !hasCompleteReleaseSigning) {
      throw new Error("X-Link APK updater: Production builds require the X-Link release keystore.");
    }

    if (hasCompleteReleaseSigning) {
      const signingConfigsMarker = `            keyPassword 'android'
        }
    }
    buildTypes {`;
      const signingConfigsReplacement = `            keyPassword 'android'
        }
        release {
            storeFile file(System.getenv('XLINK_BILLING_KEYSTORE_PATH'))
            storePassword System.getenv('XLINK_BILLING_KEYSTORE_PASSWORD')
            keyAlias System.getenv('XLINK_BILLING_KEY_ALIAS')
            keyPassword System.getenv('XLINK_BILLING_KEY_PASSWORD')
        }
    }
    buildTypes {`;

      if (!contents.includes('XLINK_BILLING_KEYSTORE_PATH')) {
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

      return mod;
    },
  ]);

  return config;
}

module.exports = withXlinkApkUpdater;