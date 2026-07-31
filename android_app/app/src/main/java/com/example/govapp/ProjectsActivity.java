package com.example.govapp;

import android.app.AlertDialog;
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

public class ProjectsActivity extends AppCompatActivity {
    private RecyclerView recyclerView;
    private ListAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_projects);

        findViewById(R.id.btnBack).setOnClickListener(v -> finish());

        recyclerView = findViewById(R.id.recyclerView);
        recyclerView.setLayoutManager(new LinearLayoutManager(this));
        adapter = new ListAdapter();
        recyclerView.setAdapter(adapter);

        findViewById(R.id.fabAdd).setOnClickListener(v -> showCreateDialog());

        loadProjects();
    }

    private void loadProjects() {
        NetworkUtils.get(this, "projects", new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(ProjectsActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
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
                    Toast.makeText(ProjectsActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(ProjectsActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }

    private void showCreateDialog() {
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_project, null, false);
        EditText etName = view.findViewById(R.id.etName);
        EditText etDescription = view.findViewById(R.id.etDescription);
        EditText etStart = view.findViewById(R.id.etStart);
        EditText etEnd = view.findViewById(R.id.etEnd);

        new AlertDialog.Builder(this)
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
                            Toast.makeText(ProjectsActivity.this, "创建成功", Toast.LENGTH_SHORT).show();
                            loadProjects();
                        } else {
                            Toast.makeText(ProjectsActivity.this, res.optString("msg", "创建失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(ProjectsActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(ProjectsActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "创建失败", Toast.LENGTH_SHORT).show();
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
            holder.tvTitle.setText(item.optString("name"));
            String status = item.optString("status");
            String owner = item.optString("owner_name");
            holder.tvDate.setText("状态: " + status + "  负责人: " + owner);

            holder.itemView.setOnClickListener(v -> {
                int id = item.optInt("id", 0);
                if (id > 0) {
                    android.content.Intent intent = new android.content.Intent(ProjectsActivity.this, ProjectDetailActivity.class);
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
}
