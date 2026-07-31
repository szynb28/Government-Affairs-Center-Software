package com.example.govapp;

import android.content.Intent;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.content.SharedPreferences;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.app.ActivityCompat;
import androidx.core.content.ContextCompat;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.floatingactionbutton.FloatingActionButton;
import com.google.zxing.integration.android.IntentIntegrator;
import com.google.zxing.integration.android.IntentResult;

import org.json.JSONArray;
import org.json.JSONObject;

import java.nio.charset.StandardCharsets;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.UUID;

import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;

public class HomeActivity extends AppCompatActivity {

    private static final String PREF_NAME = "AppPrefs";
    private static final String KEY_TWOFA_DEVICE_ID = "twofa_device_id";
    private static final String KEY_TWOFA_SECRET_PREFIX = "twofa_device_secret_uid_";

    private TextView tvHeaderTitle;
    private RecyclerView recyclerView;
    private View tabAnnouncements;
    private View tabProjects;
    private View tabCalendar;
    private View tabNotes;
    private View tabSettings;
    private ListAdapter adapter;
    private int currentTab = 0;

    private FloatingActionButton fabAdd;

    private ImageView btnScan;

    private ScrollView settingsPanel;
    private TextView tvAccountInfo;
    private TextView tvVersionInfo;
    private EditText etOldPassword;
    private EditText etNewPassword;
    private TextView btnChangePassword;
    private TextView btnRefreshLogs;
    private TextView tvLoginLogs;
    private TextView btnOpenWeb;
    private TextView btnLogout2;

    private final SimpleDateFormat dayFormat = new SimpleDateFormat("yyyy-MM-dd", Locale.getDefault());
    private View loadingOverlay;
    private TextView tvLoadingText;

    private final Handler notifHandler = new Handler(Looper.getMainLooper());
    private Runnable notifRunnable;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_home);

        tvHeaderTitle = findViewById(R.id.tvHeaderTitle);
        recyclerView = findViewById(R.id.recyclerView);
        tabAnnouncements = findViewById(R.id.tabAnnouncements);
        tabProjects = findViewById(R.id.tabProjects);
        tabCalendar = findViewById(R.id.tabCalendar);
        tabNotes = findViewById(R.id.tabNotes);
        tabSettings = findViewById(R.id.tabSettings);

        fabAdd = findViewById(R.id.fabAdd);
        fabAdd.setOnClickListener(v -> onAddClicked());

        btnScan = findViewById(R.id.btnScan);
        btnScan.setOnClickListener(v -> startTwofactorScan());

        settingsPanel = findViewById(R.id.settingsPanel);
        tvAccountInfo = findViewById(R.id.tvAccountInfo);
        tvVersionInfo = findViewById(R.id.tvVersionInfo);
        etOldPassword = findViewById(R.id.etOldPassword);
        etNewPassword = findViewById(R.id.etNewPassword);
        btnChangePassword = findViewById(R.id.btnChangePassword);
        btnRefreshLogs = findViewById(R.id.btnRefreshLogs);
        tvLoginLogs = findViewById(R.id.tvLoginLogs);
        btnOpenWeb = findViewById(R.id.btnOpenWeb);
        btnLogout2 = findViewById(R.id.btnLogout2);

        loadingOverlay = findViewById(R.id.loadingOverlay);
        tvLoadingText = findViewById(R.id.tvLoadingText);

        recyclerView.setLayoutManager(new LinearLayoutManager(this));
        adapter = new ListAdapter();
        recyclerView.setAdapter(adapter);

        tabAnnouncements.setOnClickListener(v -> switchTab(0));
        tabProjects.setOnClickListener(v -> switchTab(1));
        tabCalendar.setOnClickListener(v -> switchTab(2));
        tabNotes.setOnClickListener(v -> switchTab(3));
        tabSettings.setOnClickListener(v -> switchTab(4));

        btnLogout2.setOnClickListener(v -> doLogout());
        btnOpenWeb.setOnClickListener(v -> startActivity(new Intent(HomeActivity.this, WebViewActivity.class)));
        btnChangePassword.setOnClickListener(v -> doChangePassword());
        btnRefreshLogs.setOnClickListener(v -> loadLoginLogs());

        requestNotificationPermissionIfNeeded();
        notifRunnable = new Runnable() {
            @Override
            public void run() {
                NotificationScheduler.checkNow(HomeActivity.this);
                notifHandler.postDelayed(this, 180_000);
            }
        };

        switchTab(0);
    }

    @Override
    protected void onResume() {
        super.onResume();
        NotificationScheduler.checkNow(this);
        if (notifRunnable != null) {
            notifHandler.removeCallbacks(notifRunnable);
            notifHandler.postDelayed(notifRunnable, 30_000);
        }
    }

    @Override
    protected void onPause() {
        super.onPause();
        if (notifRunnable != null) notifHandler.removeCallbacks(notifRunnable);
    }

    private void switchTab(int index) {
        currentTab = index;
        updateTabStyle(tabAnnouncements, index == 0);
        updateTabStyle(tabProjects, index == 1);
        updateTabStyle(tabCalendar, index == 2);
        updateTabStyle(tabNotes, index == 3);
        updateTabStyle(tabSettings, index == 4);

        if (index == 0) {
            tvHeaderTitle.setText("公告通知");
            showListMode();
            loadData("announcements");
            return;
        }
        if (index == 1) {
            tvHeaderTitle.setText("工作项目");
            showListMode();
            loadData("projects");
            return;
        }
        if (index == 2) {
            tvHeaderTitle.setText("日程安排");
            showListMode();
            String today = dayFormat.format(System.currentTimeMillis());
            loadData("calendar&start=" + today + "&end=" + today);
            return;
        }
        if (index == 3) {
            tvHeaderTitle.setText("笔记");
            showListMode();
            loadData("notes");
            return;
        }
        if (index == 4) {
            tvHeaderTitle.setText("设置");
            showSettingsMode();
            tvAccountInfo.setText("当前账号：" + NetworkUtils.getUsername(this));
            tvVersionInfo.setText(getVersionInfoText());
            loadLoginLogs();
        }
    }

    private void showListMode() {
        settingsPanel.setVisibility(View.GONE);
        recyclerView.setVisibility(View.VISIBLE);
        fabAdd.setVisibility((currentTab == 1 || currentTab == 2 || currentTab == 3) ? View.VISIBLE : View.GONE);
        if (btnScan != null) btnScan.setVisibility(View.GONE);
    }

    private void showSettingsMode() {
        recyclerView.setVisibility(View.GONE);
        settingsPanel.setVisibility(View.VISIBLE);
        fabAdd.setVisibility(View.GONE);
        if (btnScan != null) btnScan.setVisibility(View.VISIBLE);
    }

    private void updateTabStyle(View tab, boolean active) {
        tab.setSelected(active);
        if (tab instanceof ViewGroup) {
            ViewGroup vg = (ViewGroup) tab;
            for (int i = 0; i < vg.getChildCount(); i++) {
                vg.getChildAt(i).setSelected(active);
            }
        }
    }

    private void loadData(String action) {
        showLoading("加载中...");
        NetworkUtils.get(this, action, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") == 0) {
                        JSONArray data = res.optJSONArray("data");
                        List<JSONObject> list = new ArrayList<>();
                        if (data != null) {
                            for (int i = 0; i < data.length(); i++) {
                                list.add(data.getJSONObject(i));
                            }
                        }
                        adapter.setData(list);
                    } else {
                        Toast.makeText(HomeActivity.this, res.optString("msg"), Toast.LENGTH_SHORT).show();
                    }
                } catch (Exception e) {
                    Toast.makeText(HomeActivity.this, "数据解析错误", Toast.LENGTH_SHORT).show();
                } finally {
                    hideLoading();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(HomeActivity.this, error, Toast.LENGTH_SHORT).show();
                hideLoading();
            }
        });
    }

    private void onAddClicked() {
        if (currentTab == 1) {
            showCreateProjectDialog();
            return;
        }
        if (currentTab == 2) {
            showCreateCalendarDialog();
            return;
        }
        if (currentTab == 3) {
            showCreateNoteDialog();
        }
    }

    private void showCreateProjectDialog() {
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_project, null, false);
        EditText etName = view.findViewById(R.id.etName);
        EditText etDescription = view.findViewById(R.id.etDescription);
        EditText etStart = view.findViewById(R.id.etStart);
        EditText etEnd = view.findViewById(R.id.etEnd);

        new android.app.AlertDialog.Builder(this)
                .setTitle("新建项目")
                .setView(view)
                .setPositiveButton("创建", (d, w) -> {
                    String name = etName.getText().toString().trim();
                    String desc = etDescription.getText().toString().trim();
                    String start = etStart.getText().toString().trim();
                    String end = etEnd.getText().toString().trim();
                    createProject(name, desc, start, end);
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void createProject(String name, String desc, String start, String end) {
        if (name.isEmpty()) {
            Toast.makeText(this, "项目名称不能为空", Toast.LENGTH_SHORT).show();
            return;
        }
        showLoading("提交中...");
        try {
            JSONObject body = new JSONObject();
            body.put("name", name);
            body.put("description", desc);
            body.put("start_date", start);
            body.put("end_date", end);
            body.put("status", "进行中");

            NetworkUtils.post(this, "create_project", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(HomeActivity.this, "创建成功", Toast.LENGTH_SHORT).show();
                            loadData("projects");
                        } else {
                            Toast.makeText(HomeActivity.this, res.optString("msg", "创建失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(HomeActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    } finally {
                        hideLoading();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(HomeActivity.this, error, Toast.LENGTH_SHORT).show();
                    hideLoading();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "创建失败", Toast.LENGTH_SHORT).show();
            hideLoading();
        }
    }

    private void showCreateCalendarDialog() {
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_calendar, null, false);
        EditText etTitle = view.findViewById(R.id.etTitle);
        EditText etStart = view.findViewById(R.id.etStartTime);
        EditText etEnd = view.findViewById(R.id.etEndTime);
        EditText etLocation = view.findViewById(R.id.etLocation);
        EditText etDesc = view.findViewById(R.id.etDescription);
        etStart.setText("09:00");
        etEnd.setText("10:00");
        String day = dayFormat.format(System.currentTimeMillis());

        new android.app.AlertDialog.Builder(this)
                .setTitle("新增日程(" + day + ")")
                .setView(view)
                .setPositiveButton("保存", (d, w) -> {
                    String title = etTitle.getText().toString().trim();
                    String start = etStart.getText().toString().trim();
                    String end = etEnd.getText().toString().trim();
                    String location = etLocation.getText().toString().trim();
                    String desc = etDesc.getText().toString().trim();
                    createEvent(day, title, start, end, location, desc);
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void createEvent(String day, String title, String startHHmm, String endHHmm, String location, String desc) {
        if (title.isEmpty() || startHHmm.isEmpty()) {
            Toast.makeText(this, "标题和开始时间不能为空", Toast.LENGTH_SHORT).show();
            return;
        }
        String startTime = day + " " + startHHmm + ":00";
        String endTime = endHHmm.isEmpty() ? "" : (day + " " + endHHmm + ":00");
        showLoading("提交中...");
        try {
            JSONObject body = new JSONObject();
            body.put("title", title);
            body.put("start_time", startTime);
            body.put("end_time", endTime);
            body.put("location", location);
            body.put("description", desc);
            body.put("visibility", 0);

            NetworkUtils.post(this, "create_calendar_event", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(HomeActivity.this, "保存成功", Toast.LENGTH_SHORT).show();
                            loadData("calendar&start=" + day + "&end=" + day);
                        } else {
                            Toast.makeText(HomeActivity.this, res.optString("msg", "保存失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(HomeActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    } finally {
                        hideLoading();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(HomeActivity.this, error, Toast.LENGTH_SHORT).show();
                    hideLoading();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "保存失败", Toast.LENGTH_SHORT).show();
            hideLoading();
        }
    }

    private void showCreateNoteDialog() {
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_note, null, false);
        EditText etTitle = view.findViewById(R.id.etTitle);
        EditText etCategory = view.findViewById(R.id.etCategory);
        EditText etContent = view.findViewById(R.id.etContent);
        android.widget.Switch swShareAll = view.findViewById(R.id.swShareAll);
        EditText etSharedUsers = view.findViewById(R.id.etSharedUsers);

        new android.app.AlertDialog.Builder(this)
                .setTitle("新建笔记")
                .setView(view)
                .setPositiveButton("保存", (d, w) -> {
                    String title = etTitle.getText().toString().trim();
                    String category = etCategory.getText().toString().trim();
                    String content = etContent.getText().toString();
                    boolean shareAll = swShareAll.isChecked();
                    String sharedUsers = etSharedUsers.getText().toString().trim();
                    createNote(title, category, content, shareAll, sharedUsers);
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void createNote(String title, String category, String content, boolean shareAll, String sharedUsers) {
        if (title.isEmpty() || content.trim().isEmpty()) {
            Toast.makeText(this, "标题和内容不能为空", Toast.LENGTH_SHORT).show();
            return;
        }
        showLoading("提交中...");
        try {
            JSONObject body = new JSONObject();
            body.put("title", title);
            body.put("category", category);
            body.put("content_markdown", content);
            body.put("is_shared_all", shareAll);
            body.put("shared_usernames", sharedUsers);

            NetworkUtils.post(this, "create_note", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(HomeActivity.this, "保存成功", Toast.LENGTH_SHORT).show();
                            loadData("notes");
                        } else {
                            Toast.makeText(HomeActivity.this, res.optString("msg", "保存失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(HomeActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    } finally {
                        hideLoading();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(HomeActivity.this, error, Toast.LENGTH_SHORT).show();
                    hideLoading();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "保存失败", Toast.LENGTH_SHORT).show();
            hideLoading();
        }
    }

    private void doChangePassword() {
        String oldPwd = etOldPassword.getText().toString();
        String newPwd = etNewPassword.getText().toString();
        if (oldPwd.trim().isEmpty() || newPwd.trim().isEmpty()) {
            Toast.makeText(this, "请输入旧密码和新密码", Toast.LENGTH_SHORT).show();
            return;
        }
        showLoading("提交中...");
        try {
            JSONObject body = new JSONObject();
            body.put("old_password", oldPwd);
            body.put("new_password", newPwd);
            NetworkUtils.post(this, "change_password", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(HomeActivity.this, "密码已修改", Toast.LENGTH_SHORT).show();
                            etOldPassword.setText("");
                            etNewPassword.setText("");
                        } else {
                            Toast.makeText(HomeActivity.this, res.optString("msg", "修改失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(HomeActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    } finally {
                        hideLoading();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(HomeActivity.this, error, Toast.LENGTH_SHORT).show();
                    hideLoading();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "修改失败", Toast.LENGTH_SHORT).show();
            hideLoading();
        }
    }

    private void loadLoginLogs() {
        tvLoginLogs.setText("加载中...");
        showLoading("加载中...");
        NetworkUtils.get(this, "login_logs", new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        tvLoginLogs.setText(res.optString("msg", "加载失败"));
                        return;
                    }
                    JSONArray arr = res.optJSONArray("data");
                    if (arr == null || arr.length() == 0) {
                        tvLoginLogs.setText("暂无记录");
                        return;
                    }
                    StringBuilder sb = new StringBuilder();
                    for (int i = 0; i < arr.length(); i++) {
                        JSONObject row = arr.getJSONObject(i);
                        sb.append(row.optString("created_at", "")).append("  ");
                        sb.append(row.optString("action", "")).append("  ");
                        String ip = row.optString("ip", "");
                        if (ip != null && !ip.isEmpty()) sb.append(ip);
                        sb.append("\n");
                    }
                    tvLoginLogs.setText(sb.toString().trim());
                } catch (Exception e) {
                    tvLoginLogs.setText("解析失败");
                } finally {
                    hideLoading();
                }
            }

            @Override
            public void onError(String error) {
                tvLoginLogs.setText(error);
                hideLoading();
            }
        });
    }

    private void doLogout() {
        showLoading("退出中...");
        NotificationScheduler.cancel(this);
        NetworkUtils.get(this, "logout", new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                NetworkUtils.clearSession(HomeActivity.this);
                startActivity(new Intent(HomeActivity.this, LoginActivity.class));
                finish();
            }

            @Override
            public void onError(String error) {
                NetworkUtils.clearSession(HomeActivity.this);
                startActivity(new Intent(HomeActivity.this, LoginActivity.class));
                finish();
            }
        });
    }

    private void startTwofactorScan() {
        if (ContextCompat.checkSelfPermission(this, android.Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            ActivityCompat.requestPermissions(this, new String[]{android.Manifest.permission.CAMERA}, 1002);
            Toast.makeText(this, "请授予相机权限以进行扫码", Toast.LENGTH_SHORT).show();
            return;
        }
        IntentIntegrator integrator = new IntentIntegrator(this);
        integrator.setDesiredBarcodeFormats(IntentIntegrator.QR_CODE);
        integrator.setPrompt("请对准二维码进行扫码");
        integrator.setBeepEnabled(true);
        integrator.setOrientationLocked(true);
        integrator.initiateScan();
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        IntentResult result = IntentIntegrator.parseActivityResult(requestCode, resultCode, data);
        if (result != null) {
            String contents = result.getContents();
            if (contents == null || contents.trim().isEmpty()) {
                Toast.makeText(this, "已取消扫码", Toast.LENGTH_SHORT).show();
                return;
            }
            handleTwofactorQr(contents.trim());
            return;
        }
        super.onActivityResult(requestCode, resultCode, data);
    }

    private void handleTwofactorQr(String qrText) {
        Uri uri;
        try {
            uri = Uri.parse(qrText);
        } catch (Exception e) {
            Toast.makeText(this, "二维码内容无法识别", Toast.LENGTH_SHORT).show();
            return;
        }
        if (uri == null || !"govapp".equalsIgnoreCase(uri.getScheme()) || !"twofactor".equalsIgnoreCase(uri.getHost())) {
            Toast.makeText(this, "这不是系统二次认证二维码", Toast.LENGTH_SHORT).show();
            return;
        }
        String type = uri.getQueryParameter("type");
        String ridStr = uri.getQueryParameter("rid");
        String ct = uri.getQueryParameter("ct");
        int rid;
        try {
            rid = Integer.parseInt(ridStr == null ? "0" : ridStr);
        } catch (Exception e) {
            rid = 0;
        }
        if (rid <= 0 || ct == null || ct.isEmpty()) {
            Toast.makeText(this, "二维码参数缺失", Toast.LENGTH_SHORT).show();
            return;
        }
        String deviceId = getOrCreateTwofaDeviceId();
        String deviceName = Build.BRAND + " " + Build.MODEL;

        if ("bind".equalsIgnoreCase(type)) {
            doTwofactorBind(rid, ct, deviceId, deviceName);
            return;
        }
        if ("login".equalsIgnoreCase(type)) {
            String secret = getTwofaSecretForCurrentUser();
            if (secret == null || secret.isEmpty()) {
                Toast.makeText(this, "本机未绑定认证器，请先在网页版“二次认证”里扫码绑定", Toast.LENGTH_LONG).show();
                return;
            }
            String sig = hmacSha256Hex(rid + "|" + ct, secret);
            doTwofactorApproveLogin(rid, ct, deviceId, sig);
            return;
        }
        Toast.makeText(this, "未知二维码类型", Toast.LENGTH_SHORT).show();
    }

    private void doTwofactorBind(int rid, String ct, String deviceId, String deviceName) {
        showLoading("绑定中...");
        try {
            JSONObject body = new JSONObject();
            body.put("rid", rid);
            body.put("ct", ct);
            body.put("device_id", deviceId);
            body.put("device_name", deviceName);
            NetworkUtils.post(this, "twofactor_bind_confirm", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            JSONObject data = res.optJSONObject("data");
                            String secret = data != null ? data.optString("device_secret", "") : "";
                            if (!secret.isEmpty()) {
                                saveTwofaSecretForCurrentUser(secret);
                            }
                            Toast.makeText(HomeActivity.this, "绑定成功", Toast.LENGTH_SHORT).show();
                        } else {
                            Toast.makeText(HomeActivity.this, res.optString("msg", "绑定失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(HomeActivity.this, "绑定结果解析失败", Toast.LENGTH_SHORT).show();
                    } finally {
                        hideLoading();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(HomeActivity.this, error, Toast.LENGTH_SHORT).show();
                    hideLoading();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "请求构造失败", Toast.LENGTH_SHORT).show();
            hideLoading();
        }
    }

    private void doTwofactorApproveLogin(int rid, String ct, String deviceId, String sig) {
        showLoading("确认登录中...");
        try {
            JSONObject body = new JSONObject();
            body.put("rid", rid);
            body.put("ct", ct);
            body.put("device_id", deviceId);
            body.put("sig", sig);
            NetworkUtils.post(this, "twofactor_login_approve", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(HomeActivity.this, "已确认登录", Toast.LENGTH_SHORT).show();
                        } else {
                            Toast.makeText(HomeActivity.this, res.optString("msg", "确认失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(HomeActivity.this, "确认结果解析失败", Toast.LENGTH_SHORT).show();
                    } finally {
                        hideLoading();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(HomeActivity.this, error, Toast.LENGTH_SHORT).show();
                    hideLoading();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "请求构造失败", Toast.LENGTH_SHORT).show();
            hideLoading();
        }
    }

    private String getOrCreateTwofaDeviceId() {
        SharedPreferences prefs = getSharedPreferences(PREF_NAME, MODE_PRIVATE);
        String id = prefs.getString(KEY_TWOFA_DEVICE_ID, "");
        if (id == null || id.isEmpty()) {
            id = UUID.randomUUID().toString().replace("-", "");
            prefs.edit().putString(KEY_TWOFA_DEVICE_ID, id).apply();
        }
        return id;
    }

    private String getTwofaSecretForCurrentUser() {
        int uid = NetworkUtils.getUserId(this);
        if (uid <= 0) return "";
        return getSharedPreferences(PREF_NAME, MODE_PRIVATE).getString(KEY_TWOFA_SECRET_PREFIX + uid, "");
    }

    private void saveTwofaSecretForCurrentUser(String secret) {
        int uid = NetworkUtils.getUserId(this);
        if (uid <= 0) return;
        getSharedPreferences(PREF_NAME, MODE_PRIVATE).edit().putString(KEY_TWOFA_SECRET_PREFIX + uid, secret).apply();
    }

    private static String hmacSha256Hex(String data, String key) {
        try {
            Mac mac = Mac.getInstance("HmacSHA256");
            SecretKeySpec secretKey = new SecretKeySpec(key.getBytes(StandardCharsets.UTF_8), "HmacSHA256");
            mac.init(secretKey);
            byte[] raw = mac.doFinal(data.getBytes(StandardCharsets.UTF_8));
            StringBuilder sb = new StringBuilder(raw.length * 2);
            for (byte b : raw) {
                sb.append(String.format(Locale.US, "%02x", b));
            }
            return sb.toString();
        } catch (Exception e) {
            return "";
        }
    }

    private void showLoading(String text) {
        if (tvLoadingText != null && text != null) tvLoadingText.setText(text);
        if (loadingOverlay != null) loadingOverlay.setVisibility(View.VISIBLE);
    }

    private void hideLoading() {
        if (loadingOverlay != null) loadingOverlay.setVisibility(View.GONE);
    }

    private void requestNotificationPermissionIfNeeded() {
        if (android.os.Build.VERSION.SDK_INT < 33) return;
        if (ActivityCompat.checkSelfPermission(this, android.Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED) {
            return;
        }
        ActivityCompat.requestPermissions(this, new String[]{android.Manifest.permission.POST_NOTIFICATIONS}, 1001);
    }

    private String getVersionInfoText() {
        try {
            PackageInfo info = getPackageManager().getPackageInfo(getPackageName(), 0);
            String name = info.versionName == null ? "" : info.versionName;
            long code = android.os.Build.VERSION.SDK_INT >= android.os.Build.VERSION_CODES.P ? info.getLongVersionCode() : info.versionCode;
            return "版本: " + name + "\n版本代码: " + code;
        } catch (Exception e) {
            return "版本信息获取失败";
        }
    }

    class ListAdapter extends RecyclerView.Adapter<ListAdapter.VH> {
        private List<JSONObject> data = new ArrayList<>();

        public void setData(List<JSONObject> list) {
            this.data = list;
            notifyDataSetChanged();
        }

        @NonNull
        @Override
        public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View v = LayoutInflater.from(parent.getContext()).inflate(R.layout.item_common, parent, false);
            return new VH(v);
        }

        @Override
        public void onBindViewHolder(@NonNull VH holder, int position) {
            JSONObject item = data.get(position);
            if (currentTab == 0) {
                holder.tvTitle.setText(item.optString("title"));
                holder.tvDate.setText(item.optString("publish_time"));
                int id = item.optInt("id", 0);
                holder.itemView.setOnClickListener(v -> {
                    if (id > 0) {
                        Intent intent = new Intent(HomeActivity.this, AnnouncementDetailActivity.class);
                        intent.putExtra("id", id);
                        startActivity(intent);
                    }
                });
                return;
            }
            if (currentTab == 1) {
                holder.tvTitle.setText(item.optString("name"));
                String status = item.optString("status");
                String owner = item.optString("owner_name");
                holder.tvDate.setText("状态: " + status + "  负责人: " + owner);
                int id = item.optInt("id", 0);
                holder.itemView.setOnClickListener(v -> {
                    if (id > 0) {
                        Intent intent = new Intent(HomeActivity.this, ProjectDetailActivity.class);
                        intent.putExtra("id", id);
                        startActivity(intent);
                    }
                });
                return;
            }
            if (currentTab == 2) {
                holder.tvTitle.setText(item.optString("title"));
                String start = item.optString("start_time");
                String end = item.optString("end_time");
                holder.tvDate.setText((end == null || end.isEmpty()) ? start : (start + " - " + end));
                holder.itemView.setOnClickListener(v -> {
                    String day = "";
                    if (start != null && start.length() >= 10) {
                        day = start.substring(0, 10);
                    }
                    Intent intent = new Intent(HomeActivity.this, CalendarActivity.class);
                    if (!day.isEmpty()) intent.putExtra("selected_day", day);
                    startActivity(intent);
                });
                return;
            }
            if (currentTab == 3) {
                holder.tvTitle.setText(item.optString("title"));
                String category = item.optString("category");
                holder.tvDate.setText(category == null ? "" : category);
                int id = item.optInt("id", 0);
                holder.itemView.setOnClickListener(v -> {
                    if (id > 0) {
                        Intent intent = new Intent(HomeActivity.this, NoteDetailActivity.class);
                        intent.putExtra("id", id);
                        startActivity(intent);
                    }
                });
            }
        }

        @Override
        public int getItemCount() {
            return data.size();
        }

        class VH extends RecyclerView.ViewHolder {
            TextView tvTitle, tvDate;
            public VH(@NonNull View itemView) {
                super(itemView);
                tvTitle = itemView.findViewById(R.id.tvTitle);
                tvDate = itemView.findViewById(R.id.tvDate);
            }
        }
    }
}
