package com.example.govapp;

import android.app.DownloadManager;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;

public class UpdateReceiver extends BroadcastReceiver {
    private static final String PREF_NAME = "AppPrefs";
    private static final String KEY_DOWNLOAD_ID = "update_download_id";

    @Override
    public void onReceive(Context context, Intent intent) {
        if (intent == null) return;
        if (!DownloadManager.ACTION_DOWNLOAD_COMPLETE.equals(intent.getAction())) return;

        long id = intent.getLongExtra(DownloadManager.EXTRA_DOWNLOAD_ID, -1);
        SharedPreferences prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);
        long expected = prefs.getLong(KEY_DOWNLOAD_ID, -1);
        if (expected <= 0 || id != expected) return;

        UpdateManager.tryInstallDownloadedApk(context);
    }
}
