package com.example.govapp;

import android.app.Activity;
import android.app.AlertDialog;
import android.app.DownloadManager;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.provider.Settings;
import android.widget.Toast;

import androidx.core.content.FileProvider;

import org.json.JSONObject;

import java.io.File;

public final class UpdateManager {
    private static final String PREF_NAME = "AppPrefs";
    private static final String KEY_DOWNLOAD_ID = "update_download_id";
    private static final String KEY_APK_PATH = "update_apk_path";
    private static final String KEY_IGNORED_VERSION_CODE = "update_ignored_version_code";

    private UpdateManager() {}

    public static void checkOnLaunch(Activity activity, Runnable continueLaunch) {
        int currentCode = getCurrentVersionCode(activity);
        String currentName = getCurrentVersionName(activity);
        String action = "check_update&version_code=" + currentCode;
        NetworkUtils.get(activity, action, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        continueLaunch.run();
                        return;
                    }
                    JSONObject data = res.optJSONObject("data");
                    if (data == null || !data.optBoolean("has_update", false)) {
                        continueLaunch.run();
                        return;
                    }
                    int latestCode = data.optInt("version_code", 0);
                    String latestName = data.optString("version_name", "");
                    String apkUrl = data.optString("apk_url", "");
                    String changelog = data.optString("changelog", "");
                    boolean force = data.optBoolean("force", false);
                    
                    if (latestCode <= currentCode || apkUrl == null || apkUrl.trim().isEmpty()) {
                        continueLaunch.run();
                        return;
                    }
                    SharedPreferences prefs = activity.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);
                    int ignored = prefs.getInt(KEY_IGNORED_VERSION_CODE, 0);
                    if (!force && ignored == latestCode) {
                        continueLaunch.run();
                        return;
                    }

                    String title = "发现新版本 " + latestName;
                    String baseInfo = "当前版本: " + currentName + " (" + currentCode + ")\n最新版本: " + latestName + " (" + latestCode + ")";
                    String msg = (changelog == null || changelog.isEmpty())
                            ? baseInfo
                            : (changelog + "\n\n" + baseInfo);

                    AlertDialog.Builder b = new AlertDialog.Builder(activity)
                            .setTitle(title)
                            .setMessage(msg)
                            .setCancelable(!force)
                            .setPositiveButton("立即更新", (d, w) -> {
                                prefs.edit().remove(KEY_IGNORED_VERSION_CODE).apply();
                                downloadAndInstall(activity, apkUrl);
                            });

                    if (!force) {
                        b.setNegativeButton("稍后", (d, w) -> {
                            prefs.edit().putInt(KEY_IGNORED_VERSION_CODE, latestCode).apply();
                            continueLaunch.run();
                        });
                    }
                    b.show();
                } catch (Exception e) {
                    continueLaunch.run();
                }
            }

            @Override
            public void onError(String error) {
                continueLaunch.run();
            }
        });
    }

    private static int getCurrentVersionCode(Context context) {
        try {
            PackageInfo info = context.getPackageManager().getPackageInfo(context.getPackageName(), 0);
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                long code = info.getLongVersionCode();
                return code > Integer.MAX_VALUE ? Integer.MAX_VALUE : (int) code;
            }
            return info.versionCode;
        } catch (PackageManager.NameNotFoundException e) {
            return 1;
        }
    }

    private static String getCurrentVersionName(Context context) {
        try {
            PackageInfo info = context.getPackageManager().getPackageInfo(context.getPackageName(), 0);
            return info.versionName != null ? info.versionName : "";
        } catch (PackageManager.NameNotFoundException e) {
            return "";
        }
    }

    private static void downloadAndInstall(Activity activity, String apkUrl) {
        if (apkUrl == null || apkUrl.isEmpty()) {
            Toast.makeText(activity, "更新地址无效", Toast.LENGTH_SHORT).show();
            return;
        }
        try {
            Uri uri = Uri.parse(apkUrl);
            DownloadManager dm = (DownloadManager) activity.getSystemService(Context.DOWNLOAD_SERVICE);
            DownloadManager.Request req = new DownloadManager.Request(uri);
            req.setTitle("正在下载更新");
            req.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            req.setMimeType("application/vnd.android.package-archive");

            File dir = activity.getExternalFilesDir(null);
            if (dir == null) {
                Toast.makeText(activity, "存储不可用", Toast.LENGTH_SHORT).show();
                return;
            }
            String fileName = "update.apk";
            req.setDestinationInExternalFilesDir(activity, null, fileName);

            long id = dm.enqueue(req);
            SharedPreferences prefs = activity.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);
            prefs.edit()
                    .putLong(KEY_DOWNLOAD_ID, id)
                    .putString(KEY_APK_PATH, new File(dir, fileName).getAbsolutePath())
                    .apply();

            Toast.makeText(activity, "开始下载更新", Toast.LENGTH_SHORT).show();
        } catch (Exception e) {
            Toast.makeText(activity, "下载失败: " + e.getMessage(), Toast.LENGTH_SHORT).show();
        }
    }

    public static void tryInstallDownloadedApk(Context context) {
        SharedPreferences prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);
        String apkPath = prefs.getString(KEY_APK_PATH, null);
        if (apkPath == null) return;
        File apk = new File(apkPath);
        if (!apk.exists()) return;

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            if (!context.getPackageManager().canRequestPackageInstalls()) {
                Intent intent = new Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES)
                        .setData(Uri.parse("package:" + context.getPackageName()))
                        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
                context.startActivity(intent);
                Toast.makeText(context, "请允许安装未知来源应用后重试", Toast.LENGTH_LONG).show();
                return;
            }
        }

        Uri contentUri = FileProvider.getUriForFile(
                context,
                context.getPackageName() + ".fileprovider",
                apk
        );
        Intent intent = new Intent(Intent.ACTION_VIEW);
        intent.setDataAndType(contentUri, "application/vnd.android.package-archive");
        intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        intent.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        context.startActivity(intent);
    }
}
