package com.example.govapp;

import android.os.Bundle;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONObject;

public class AnnouncementDetailActivity extends AppCompatActivity {
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_announcement_detail);

        int id = getIntent().getIntExtra("id", 0);
        if (id <= 0) {
            finish();
            return;
        }

        TextView tvTitle = findViewById(R.id.tvTitle);
        TextView tvMeta = findViewById(R.id.tvMeta);
        WebView webView = findViewById(R.id.webView);

        findViewById(R.id.btnBack).setOnClickListener(v -> finish());

        WebSettings s = webView.getSettings();
        s.setJavaScriptEnabled(false);
        s.setDomStorageEnabled(false);

        NetworkUtils.get(this, "announcement_detail&id=" + id, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(AnnouncementDetailActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
                        return;
                    }
                    JSONObject data = res.optJSONObject("data");
                    if (data == null) {
                        Toast.makeText(AnnouncementDetailActivity.this, "公告不存在", Toast.LENGTH_SHORT).show();
                        return;
                    }
                    String title = data.optString("title", "");
                    String publishTime = data.optString("publish_time", "");
                    String creator = data.optString("created_by_name", "");
                    String html = data.optString("content_html", "");

                    tvTitle.setText(title);
                    tvMeta.setText(creator + "  " + publishTime);
                    webView.loadDataWithBaseURL(ApiConfig.WEB_URL, html, "text/html", "utf-8", null);
                } catch (Exception e) {
                    Toast.makeText(AnnouncementDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(AnnouncementDetailActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }
}
