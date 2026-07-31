package com.example.govapp;

import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.os.Build;

import androidx.core.app.NotificationCompat;
import androidx.core.app.NotificationManagerCompat;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;

public class NotificationScheduler {
    private static final String PREF_NAME = "AppPrefs";
    private static final String KEY_LAST_CHECK_MS = "notif_last_check_ms";
    private static final String KEY_LAST_ANN_ID = "notif_last_announcement_id";
    private static final String KEY_NOTIFIED_CALENDAR = "notif_calendar_ids";
    private static final String KEY_NOTIFIED_PROJECT = "notif_project_keys";

    private static final String CHANNEL_ID = "govapp_alerts";
    private static final SimpleDateFormat dtFormat = new SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.getDefault());
    private static final SimpleDateFormat dayFormat = new SimpleDateFormat("yyyy-MM-dd", Locale.getDefault());

    public static void checkNow(Context context) {
        if (!NetworkUtils.isLoggedIn(context)) return;
        long nowMs = System.currentTimeMillis();
        long lastMs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).getLong(KEY_LAST_CHECK_MS, 0);
        if (nowMs - lastMs < 120_000) return;
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).edit().putLong(KEY_LAST_CHECK_MS, nowMs).apply();

        ensureChannel(context);
        checkAnnouncements(context);
        checkCalendarUpcoming(context);
        checkProjectsUpcoming(context);
    }

    public static void cancel(Context context) {
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
                .edit()
                .remove(KEY_LAST_CHECK_MS)
                .apply();
    }

    private static void ensureChannel(Context context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return;
        NotificationManager nm = (NotificationManager) context.getSystemService(Context.NOTIFICATION_SERVICE);
        if (nm == null) return;
        NotificationChannel existing = nm.getNotificationChannel(CHANNEL_ID);
        if (existing != null) return;
        NotificationChannel channel = new NotificationChannel(CHANNEL_ID, "政务通知", NotificationManager.IMPORTANCE_DEFAULT);
        channel.setDescription("公告、日程、项目提醒");
        nm.createNotificationChannel(channel);
    }

    private static void checkAnnouncements(Context context) {
        NetworkUtils.get(context, "announcements", new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) return;
                    JSONArray data = res.optJSONArray("data");
                    if (data == null || data.length() == 0) return;
                    JSONObject first = data.getJSONObject(0);
                    int id = first.optInt("id", 0);
                    String title = first.optString("title", "");
                    if (id <= 0 || title.trim().isEmpty()) return;

                    int last = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).getInt(KEY_LAST_ANN_ID, 0);
                    if (last == 0) {
                        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).edit().putInt(KEY_LAST_ANN_ID, id).apply();
                        return;
                    }
                    if (id <= last) return;
                    context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).edit().putInt(KEY_LAST_ANN_ID, id).apply();

                    Intent intent = new Intent(context, AnnouncementDetailActivity.class);
                    intent.putExtra("id", id);
                    PendingIntent pi = PendingIntent.getActivity(
                            context,
                            1000 + id,
                            intent,
                            PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0)
                    );
                    show(context, 1000 + id, "新公告通知", title, pi);
                } catch (Exception e) {
                }
            }

            @Override
            public void onError(String error) {
            }
        });
    }

    private static void checkCalendarUpcoming(Context context) {
        String today = dayFormat.format(new Date());
        NetworkUtils.get(context, "calendar&start=" + today + "&end=" + today, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) return;
                    JSONArray arr = res.optJSONArray("data");
                    if (arr == null) return;
                    long nowMs = System.currentTimeMillis();
                    long windowMs = 30 * 60 * 1000L;
                    String notified = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).getString(KEY_NOTIFIED_CALENDAR, "");

                    for (int i = 0; i < arr.length(); i++) {
                        JSONObject ev = arr.getJSONObject(i);
                        int id = ev.optInt("id", 0);
                        String title = ev.optString("title", "");
                        String start = ev.optString("start_time", "");
                        if (id <= 0 || title.trim().isEmpty() || start.trim().isEmpty()) continue;
                        if (notified.contains("," + id + ",")) continue;
                        Date d = dtFormat.parse(start);
                        if (d == null) continue;
                        long diff = d.getTime() - nowMs;
                        if (diff < 0 || diff > windowMs) continue;

                        Intent intent = new Intent(context, CalendarActivity.class);
                        intent.putExtra("selected_day", today);
                        PendingIntent pi = PendingIntent.getActivity(
                                context,
                                2000 + id,
                                intent,
                                PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0)
                        );
                        show(context, 2000 + id, "日程即将开始", title + "  " + start, pi);

                        notified = appendId(notified, id);
                    }
                    context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).edit().putString(KEY_NOTIFIED_CALENDAR, limitIds(notified, 200)).apply();
                } catch (Exception e) {
                }
            }

            @Override
            public void onError(String error) {
            }
        });
    }

    private static void checkProjectsUpcoming(Context context) {
        NetworkUtils.get(context, "projects", new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) return;
                    JSONArray arr = res.optJSONArray("data");
                    if (arr == null) return;
                    String today = dayFormat.format(new Date());
                    String tomorrow = dayFormat.format(new Date(System.currentTimeMillis() + 24 * 60 * 60 * 1000L));
                    String notified = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).getString(KEY_NOTIFIED_PROJECT, "");

                    for (int i = 0; i < arr.length(); i++) {
                        JSONObject p = arr.getJSONObject(i);
                        int id = p.optInt("id", 0);
                        String name = p.optString("name", "");
                        String start = p.optString("start_date", "");
                        String end = p.optString("end_date", "");
                        if (id <= 0 || name.trim().isEmpty()) continue;

                        if (start != null && !start.trim().isEmpty()) {
                            if ((today.equals(start) || tomorrow.equals(start)) && !notified.contains(",S" + id + start + ",")) {
                                String t = today.equals(start) ? "项目今日开始" : "项目明日开始";
                                PendingIntent pi = projectPendingIntent(context, id);
                                show(context, 3000 + id, t, name + "  " + start, pi);
                                notified = notified + ",S" + id + start + ",";
                            }
                        }
                        if (end != null && !end.trim().isEmpty()) {
                            if ((today.equals(end) || tomorrow.equals(end)) && !notified.contains(",E" + id + end + ",")) {
                                String t = today.equals(end) ? "项目今日结束" : "项目明日结束";
                                PendingIntent pi = projectPendingIntent(context, id);
                                show(context, 4000 + id, t, name + "  " + end, pi);
                                notified = notified + ",E" + id + end + ",";
                            }
                        }
                    }
                    context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE).edit().putString(KEY_NOTIFIED_PROJECT, limitIds(notified, 300)).apply();
                } catch (Exception e) {
                }
            }

            @Override
            public void onError(String error) {
            }
        });
    }

    private static PendingIntent projectPendingIntent(Context context, int projectId) {
        Intent intent = new Intent(context, ProjectDetailActivity.class);
        intent.putExtra("id", projectId);
        return PendingIntent.getActivity(
                context,
                5000 + projectId,
                intent,
                PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0)
        );
    }

    private static void show(Context context, int id, String title, String text, PendingIntent intent) {
        NotificationCompat.Builder b = new NotificationCompat.Builder(context, CHANNEL_ID)
                .setSmallIcon(android.R.drawable.ic_dialog_info)
                .setContentTitle(title)
                .setContentText(text)
                .setStyle(new NotificationCompat.BigTextStyle().bigText(text))
                .setAutoCancel(true)
                .setContentIntent(intent)
                .setPriority(NotificationCompat.PRIORITY_DEFAULT);
        NotificationManagerCompat.from(context).notify(id, b.build());
    }

    private static String appendId(String s, int id) {
        if (s == null) s = "";
        if (!s.contains("," + id + ",")) s = s + "," + id + ",";
        return s;
    }

    private static String limitIds(String s, int maxCount) {
        if (s == null) return "";
        String[] parts = s.split(",");
        int count = 0;
        StringBuilder sb = new StringBuilder(",");
        for (int i = parts.length - 1; i >= 0; i--) {
            String p = parts[i].trim();
            if (p.isEmpty()) continue;
            sb.insert(1, p + ",");
            count++;
            if (count >= maxCount) break;
        }
        return sb.toString();
    }
}

