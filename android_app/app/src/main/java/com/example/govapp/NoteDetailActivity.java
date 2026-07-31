package com.example.govapp;

import android.app.AlertDialog;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.widget.EditText;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONArray;
import org.json.JSONObject;

public class NoteDetailActivity extends AppCompatActivity {
    private int noteId;
    private JSONObject currentNote;

    private TextView tvTitle;
    private TextView tvMeta;
    private TextView tvContent;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_note_detail);

        noteId = getIntent().getIntExtra("id", 0);
        if (noteId <= 0) {
            finish();
            return;
        }

        findViewById(R.id.btnBack).setOnClickListener(v -> finish());
        findViewById(R.id.btnEdit).setOnClickListener(v -> showEditDialog());
        findViewById(R.id.btnHistory).setOnClickListener(v -> showHistoryDialog());

        tvTitle = findViewById(R.id.tvTitle);
        tvMeta = findViewById(R.id.tvMeta);
        tvContent = findViewById(R.id.tvContent);
    }

    @Override
    protected void onResume() {
        super.onResume();
        loadNote();
    }

    private void loadNote() {
        NetworkUtils.get(this, "note_detail&id=" + noteId, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(NoteDetailActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
                        return;
                    }
                    JSONObject data = res.optJSONObject("data");
                    if (data == null) {
                        Toast.makeText(NoteDetailActivity.this, "笔记不存在", Toast.LENGTH_SHORT).show();
                        return;
                    }
                    currentNote = data;
                    tvTitle.setText(data.optString("title", ""));
                    String category = data.optString("category", "");
                    String updatedAt = data.optString("updated_at", "");
                    String share = data.optInt("is_shared_all", 0) == 1 ? "全员可见" : data.optString("shared_usernames", "");
                    String meta = (category == null ? "" : category) + "  " + updatedAt;
                    if (share != null && !share.trim().isEmpty()) meta = meta + "  ·  " + share;
                    tvMeta.setText(meta);
                    tvContent.setText(data.optString("content_markdown", ""));
                } catch (Exception e) {
                    Toast.makeText(NoteDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(NoteDetailActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }

    private void showEditDialog() {
        if (currentNote == null) {
            Toast.makeText(this, "正在加载", Toast.LENGTH_SHORT).show();
            return;
        }
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_note, null, false);
        EditText etTitle = view.findViewById(R.id.etTitle);
        EditText etCategory = view.findViewById(R.id.etCategory);
        EditText etContent = view.findViewById(R.id.etContent);
        android.widget.Switch swShareAll = view.findViewById(R.id.swShareAll);
        EditText etSharedUsers = view.findViewById(R.id.etSharedUsers);

        etTitle.setText(currentNote.optString("title", ""));
        etCategory.setText(currentNote.optString("category", ""));
        etContent.setText(currentNote.optString("content_markdown", ""));
        swShareAll.setChecked(currentNote.optInt("is_shared_all", 0) == 1);
        etSharedUsers.setText(currentNote.optString("shared_usernames", ""));

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("编辑笔记")
                .setView(view)
                .setPositiveButton("保存", null)
                .setNegativeButton("取消", null)
                .setNeutralButton("删除", null)
                .show();

        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String title = etTitle.getText().toString().trim();
            String category = etCategory.getText().toString().trim();
            String content = etContent.getText().toString();
            boolean shareAll = swShareAll.isChecked();
            String sharedUsers = etSharedUsers.getText().toString().trim();
            updateNote(title, category, content, shareAll, sharedUsers, dialog);
        });

        dialog.getButton(AlertDialog.BUTTON_NEUTRAL).setOnClickListener(v -> {
            new AlertDialog.Builder(this)
                    .setTitle("确认删除")
                    .setMessage("删除后不可恢复，确定删除该笔记？")
                    .setPositiveButton("删除", (d2, w2) -> deleteNote())
                    .setNegativeButton("取消", null)
                    .show();
        });
    }

    private void updateNote(String title, String category, String content, boolean shareAll, String sharedUsers, AlertDialog dialog) {
        if (title.isEmpty() || content.trim().isEmpty()) {
            Toast.makeText(this, "标题和内容不能为空", Toast.LENGTH_SHORT).show();
            return;
        }
        try {
            JSONObject body = new JSONObject();
            body.put("id", noteId);
            body.put("title", title);
            body.put("category", category);
            body.put("content_markdown", content);
            body.put("is_shared_all", shareAll);
            body.put("shared_usernames", sharedUsers);

            NetworkUtils.post(this, "update_note", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(NoteDetailActivity.this, "已保存", Toast.LENGTH_SHORT).show();
                            dialog.dismiss();
                            loadNote();
                        } else {
                            Toast.makeText(NoteDetailActivity.this, res.optString("msg", "保存失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(NoteDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(NoteDetailActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "保存失败", Toast.LENGTH_SHORT).show();
        }
    }

    private void deleteNote() {
        try {
            JSONObject body = new JSONObject();
            body.put("id", noteId);
            NetworkUtils.post(this, "delete_note", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(NoteDetailActivity.this, "已删除", Toast.LENGTH_SHORT).show();
                            finish();
                        } else {
                            Toast.makeText(NoteDetailActivity.this, res.optString("msg", "删除失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(NoteDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(NoteDetailActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "删除失败", Toast.LENGTH_SHORT).show();
        }
    }

    private void showHistoryDialog() {
        NetworkUtils.get(this, "note_versions&id=" + noteId, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(NoteDetailActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
                        return;
                    }
                    JSONArray arr = res.optJSONArray("data");
                    if (arr == null || arr.length() == 0) {
                        Toast.makeText(NoteDetailActivity.this, "暂无历史版本", Toast.LENGTH_SHORT).show();
                        return;
                    }
                    String[] items = new String[arr.length()];
                    int[] ids = new int[arr.length()];
                    for (int i = 0; i < arr.length(); i++) {
                        JSONObject v = arr.getJSONObject(i);
                        ids[i] = v.optInt("id", 0);
                        items[i] = "v" + v.optInt("version_no", 0) + "  " + v.optString("created_at", "");
                    }
                    new AlertDialog.Builder(NoteDetailActivity.this)
                            .setTitle("历史版本")
                            .setItems(items, (d, which) -> loadVersion(ids[which]))
                            .setNegativeButton("关闭", null)
                            .show();
                } catch (Exception e) {
                    Toast.makeText(NoteDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(NoteDetailActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }

    private void loadVersion(int versionId) {
        if (versionId <= 0) return;
        NetworkUtils.get(this, "note_version_detail&version_id=" + versionId, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(NoteDetailActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
                        return;
                    }
                    JSONObject data = res.optJSONObject("data");
                    if (data == null) return;
                    String content = data.optString("content_markdown", "");
                    new AlertDialog.Builder(NoteDetailActivity.this)
                            .setTitle("版本 v" + data.optInt("version_no", 0))
                            .setMessage(content.isEmpty() ? "空" : content)
                            .setPositiveButton("关闭", null)
                            .show();
                } catch (Exception e) {
                    Toast.makeText(NoteDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(NoteDetailActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }
}
