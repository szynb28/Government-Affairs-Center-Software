package com.example.govapp;

import android.content.Context;
import android.content.SharedPreferences;
import android.os.Handler;
import android.os.Looper;
import android.util.Log;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.List;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class NetworkUtils {
    private static final String TAG = "NetworkUtils";
    private static final String PREF_NAME = "AppPrefs";
    private static final String KEY_COOKIE = "cookie";
    private static final String KEY_USER_ID = "user_id";
    private static final String KEY_USERNAME = "username";
    private static final ExecutorService executor = Executors.newSingleThreadExecutor();
    private static final Handler mainHandler = new Handler(Looper.getMainLooper());

    public interface Callback {
        void onSuccess(String response);
        void onError(String error);
    }

    public static void post(Context context, String action, JSONObject jsonBody, Callback callback) {
        request(context, "POST", action, jsonBody, callback);
    }

    public static void get(Context context, String action, Callback callback) {
        request(context, "GET", action, null, callback);
    }

    private static void request(Context context, String method, String action, JSONObject jsonBody, Callback callback) {
        executor.execute(() -> {
            HttpURLConnection conn = null;
            try {
                String urlStr = ApiConfig.BASE_URL + "?action=" + action;
                URL url = new URL(urlStr);
                SharedPreferences prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);

                int redirectCount = 0;
                String currentMethod = method;
                JSONObject currentBody = jsonBody;
                int code;
                String contentType;
                while (true) {
                    conn = (HttpURLConnection) url.openConnection();
                    conn.setInstanceFollowRedirects(false);
                    conn.setRequestMethod(currentMethod);
                    conn.setConnectTimeout(10000);
                    conn.setReadTimeout(10000);
                    conn.setDoInput(true);

                    conn.setRequestProperty("Content-Type", "application/json; charset=utf-8");
                    conn.setRequestProperty("Accept", "application/json");
                    conn.setRequestProperty("User-Agent", "GovAndroidApp/1.0");

                    String cookie = prefs.getString(KEY_COOKIE, null);
                    if (cookie != null) {
                        conn.setRequestProperty("Cookie", cookie);
                    }

                    if ("POST".equals(currentMethod) && currentBody != null) {
                        conn.setDoOutput(true);
                        try (OutputStream os = conn.getOutputStream()) {
                            byte[] input = currentBody.toString().getBytes(StandardCharsets.UTF_8);
                            os.write(input, 0, input.length);
                        }
                    }

                    code = conn.getResponseCode();
                    contentType = conn.getHeaderField("Content-Type");
                    Log.d(TAG, "Request: " + currentMethod + " " + url + " -> " + code + " (" + contentType + ")");

                    if ((code == 301 || code == 302 || code == 303 || code == 307 || code == 308) && redirectCount < 3) {
                        String location = conn.getHeaderField("Location");
                        if (location != null && !location.isEmpty()) {
                            URL newUrl = new URL(url, location);
                            if (code == 303) {
                                currentMethod = "GET";
                                currentBody = null;
                            }
                            url = newUrl;
                            redirectCount++;
                            conn.disconnect();
                            conn = null;
                            continue;
                        }
                    }
                    break;
                }

                String setCookie = conn.getHeaderField("Set-Cookie");
                if (setCookie != null && !setCookie.isEmpty()) {
                    String[] parts = setCookie.split(";");
                    if (parts.length > 0) {
                        prefs.edit().putString(KEY_COOKIE, parts[0]).apply();
                    }
                } else {
                    Map<String, List<String>> headerFields = conn.getHeaderFields();
                    if (headerFields != null) {
                        for (Map.Entry<String, List<String>> entry : headerFields.entrySet()) {
                            if (entry.getKey() != null && "set-cookie".equalsIgnoreCase(entry.getKey())) {
                                List<String> values = entry.getValue();
                                if (values != null && !values.isEmpty()) {
                                    String[] parts = values.get(0).split(";");
                                    if (parts.length > 0) {
                                        prefs.edit().putString(KEY_COOKIE, parts[0]).apply();
                                    }
                                }
                            }
                        }
                    }
                }

                InputStream is = (code >= 200 && code < 300) ? conn.getInputStream() : conn.getErrorStream();
                StringBuilder response = new StringBuilder();
                if (is != null) {
                    try (BufferedReader br = new BufferedReader(new InputStreamReader(is, StandardCharsets.UTF_8))) {
                        String line;
                        while ((line = br.readLine()) != null) {
                            response.append(line);
                        }
                    }
                }

                final int finalCode = code;
                final String finalContentType = contentType;
                final String result = response.toString();
                Log.d(TAG, "Response: " + result);

                // 检查是否为 HTML 错误页面
                if (result.trim().startsWith("<") || result.contains("<html>")) {
                    Log.e(TAG, "HTML Error Response: " + result);
                    mainHandler.post(() -> callback.onError("服务器错误: 接口返回了 HTML 页面而非 JSON。\n多见于 http->https 跳转或服务器 404/500。"));
                    return;
                }
                if (finalContentType != null && !finalContentType.toLowerCase().contains("application/json") && !result.trim().startsWith("{")) {
                    mainHandler.post(() -> callback.onError("服务器错误: Content-Type 非 JSON (" + finalContentType + ")"));
                    return;
                }

                if (finalCode >= 200 && finalCode < 300) {
                    mainHandler.post(() -> callback.onSuccess(result));
                } else {
                    mainHandler.post(() -> callback.onError("Error " + finalCode + ": " + result));
                }

            } catch (Exception e) {
                Log.e(TAG, "Request failed", e);
                mainHandler.post(() -> callback.onError("Network Error: " + e.getMessage()));
            } finally {
                if (conn != null) conn.disconnect();
            }
        });
    }
    
    public static void clearCookie(Context context) {
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
                .edit().remove(KEY_COOKIE).apply();
    }

    public static void clearSession(Context context) {
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
                .edit()
                .remove(KEY_COOKIE)
                .remove(KEY_USER_ID)
                .remove(KEY_USERNAME)
                .apply();
    }
    
    public static boolean isLoggedIn(Context context) {
         return context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
                .getString(KEY_COOKIE, null) != null;
    }

    public static void saveUser(Context context, int userId, String username) {
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
                .edit()
                .putInt(KEY_USER_ID, userId)
                .putString(KEY_USERNAME, username)
                .apply();
    }

    public static int getUserId(Context context) {
        return context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
                .getInt(KEY_USER_ID, 0);
    }

    public static String getUsername(Context context) {
        return context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
                .getString(KEY_USERNAME, "");
    }
}
