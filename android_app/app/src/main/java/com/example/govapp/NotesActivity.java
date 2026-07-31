package com.example.govapp;

import android.app.AlertDialog;
import android.content.Intent;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.TextView;
import android.widget.Toast;

import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

public class NotesActivity extends AppCompatActivity {
    private RecyclerView recyclerView;
    private ListAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_notes);

        findViewById(R.id.btnBack).setOnClickListener(v -> finish());

        recyclerView = findViewById(R.id.recyclerView);
        recyclerView.setLayoutManager(new LinearLayoutManager(this));
        adapter = new ListAdapter();
        recyclerView.setAdapter(adapter);

        findViewById(R.id.fabAdd).setOnClickListener(v -> showCreateDialog());

        loadNotes();
    }

    private void loadNotes() {
        NetworkUtils.get(this, "notes", new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(NotesActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
                        return;
                    }
                    JSONArray arr = res.optJSONArray("data");
                    List<JSONObject> list = new ArrayList<>();
                    if (arr != null) {
                        for (int i = 0; i < arr.length(); i++) {
                            list.add(arr.getJSONObject(i));
                        }
                    }
                    adapter.setData(list);
                } catch (Exception e) {
                    Toast.makeText(NotesActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(NotesActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }

    private void showCreateDialog() {
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_note, null, false);
        EditText etTitle = view.findViewById(R.id.etTitle);
        EditText etCategory = view.findViewById(R.id.etCategory);
        EditText etContent = view.findViewById(R.id.etContent);
        android.widget.Switch swShareAll = view.findViewById(R.id.swShareAll);
        EditText etSharedUsers = view.findViewById(R.id.etSharedUsers);

        new AlertDialog.Builder(this)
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
                            Toast.makeText(NotesActivity.this, "保存成功", Toast.LENGTH_SHORT).show();
                            loadNotes();
                        } else {
                            Toast.makeText(NotesActivity.this, res.optString("msg", "保存失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(NotesActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(NotesActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "保存失败", Toast.LENGTH_SHORT).show();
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
            holder.tvTitle.setText(item.optString("title"));
            holder.tvDate.setText(item.optString("category", ""));
            int id = item.optInt("id", 0);
            holder.itemView.setOnClickListener(v -> {
                if (id > 0) {
                    Intent intent = new Intent(NotesActivity.this, NoteDetailActivity.class);
                    intent.putExtra("id", id);
                    startActivity(intent);
                }
            });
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

    @Override
    protected void onResume() {
        super.onResume();
        loadNotes();
    }
}
