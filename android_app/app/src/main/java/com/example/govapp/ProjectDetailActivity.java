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

public class ProjectDetailActivity extends AppCompatActivity {
    private int projectId;
    private JSONObject project;

    private TextView tvProjectName;
    private TextView tvProjectMeta;
    private TextView tvCollaborators;
    private TextView tvDescription;
    private TextView btnEditCollaborators;

    private FollowupAdapter followupAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_project_detail);

        projectId = getIntent().getIntExtra("id", 0);
        if (projectId <= 0) {
            finish();
            return;
        }

        findViewById(R.id.btnBack).setOnClickListener(v -> finish());

        tvProjectName = findViewById(R.id.tvProjectName);
        tvProjectMeta = findViewById(R.id.tvProjectMeta);
        tvCollaborators = findViewById(R.id.tvCollaborators);
        tvDescription = findViewById(R.id.tvDescription);
        btnEditCollaborators = findViewById(R.id.btnEditCollaborators);

        RecyclerView recycler = findViewById(R.id.recyclerFollowups);
        recycler.setLayoutManager(new LinearLayoutManager(this));
        followupAdapter = new FollowupAdapter();
        recycler.setAdapter(followupAdapter);

        findViewById(R.id.fabAddFollowup).setOnClickListener(v -> showAddFollowupDialog());
        btnEditCollaborators.setOnClickListener(v -> showEditCollaboratorsDialog());
    }

    @Override
    protected void onResume() {
        super.onResume();
        loadProject();
        loadFollowups();
    }

    private void loadProject() {
        NetworkUtils.get(this, "project_detail&id=" + projectId, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(ProjectDetailActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
                        return;
                    }
                    JSONObject data = res.optJSONObject("data");
                    if (data == null) return;
                    project = data;
                    String name = data.optString("name", "");
                    String status = data.optString("status", "");
                    String owner = data.optString("owner_name", "");
                    String start = data.optString("start_date", "");
                    String end = data.optString("end_date", "");
                    String collaborators = data.optString("collaborators", "");
                    String desc = data.optString("description", "");

                    tvProjectName.setText(name);
                    tvProjectMeta.setText("状态: " + status + "  负责人: " + owner + "  " + start + " ~ " + end);
                    tvCollaborators.setText(collaborators == null || collaborators.trim().isEmpty() ? "无" : collaborators);
                    tvDescription.setText(desc == null || desc.trim().isEmpty() ? "暂无描述" : desc);

                    boolean isOwner = isProjectOwner(data);
                    btnEditCollaborators.setVisibility(isOwner ? View.VISIBLE : View.GONE);
                } catch (Exception e) {
                    Toast.makeText(ProjectDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(ProjectDetailActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }

    private boolean isProjectOwner(JSONObject data) {
        int ownerId = data.optInt("owner_id", -1);
        int currentUserId = NetworkUtils.getUserId(this);
        return ownerId > 0 && currentUserId > 0 && ownerId == currentUserId;
    }

    private void loadFollowups() {
        NetworkUtils.get(this, "list_project_followups&project_id=" + projectId, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(ProjectDetailActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
                        return;
                    }
                    JSONArray arr = res.optJSONArray("data");
                    List<JSONObject> list = new ArrayList<>();
                    if (arr != null) {
                        for (int i = 0; i < arr.length(); i++) {
                            list.add(arr.getJSONObject(i));
                        }
                    }
                    followupAdapter.setData(list);
                } catch (Exception e) {
                    Toast.makeText(ProjectDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(ProjectDetailActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }

    private void showEditCollaboratorsDialog() {
        if (project == null) {
            Toast.makeText(this, "正在加载", Toast.LENGTH_SHORT).show();
            return;
        }
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_edit_collaborators, null, false);
        EditText et = view.findViewById(R.id.etCollaborators);
        et.setText(project.optString("collaborators", ""));
        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("设置协作人")
                .setView(view)
                .setPositiveButton("保存", null)
                .setNegativeButton("取消", null)
                .show();
        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String collaborators = et.getText().toString().trim();
            setCollaborators(collaborators, dialog);
        });
    }

    private void setCollaborators(String collaborators, AlertDialog dialog) {
        try {
            JSONObject body = new JSONObject();
            body.put("id", projectId);
            body.put("collaborators", collaborators);
            NetworkUtils.post(this, "set_project_collaborators", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(ProjectDetailActivity.this, "已保存", Toast.LENGTH_SHORT).show();
                            dialog.dismiss();
                            loadProject();
                        } else {
                            Toast.makeText(ProjectDetailActivity.this, res.optString("msg", "保存失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(ProjectDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(ProjectDetailActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "保存失败", Toast.LENGTH_SHORT).show();
        }
    }

    private void showAddFollowupDialog() {
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_add_followup, null, false);
        EditText et = view.findViewById(R.id.etContent);
        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("新增跟进")
                .setView(view)
                .setPositiveButton("提交", null)
                .setNegativeButton("取消", null)
                .show();
        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String content = et.getText().toString().trim();
            addFollowup(content, dialog);
        });
    }

    private void addFollowup(String content, AlertDialog dialog) {
        if (content.isEmpty()) {
            Toast.makeText(this, "跟进内容不能为空", Toast.LENGTH_SHORT).show();
            return;
        }
        try {
            JSONObject body = new JSONObject();
            body.put("project_id", projectId);
            body.put("content_markdown", content);
            NetworkUtils.post(this, "add_project_followup", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(ProjectDetailActivity.this, "已提交", Toast.LENGTH_SHORT).show();
                            dialog.dismiss();
                            loadFollowups();
                        } else {
                            Toast.makeText(ProjectDetailActivity.this, res.optString("msg", "提交失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(ProjectDetailActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(ProjectDetailActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "提交失败", Toast.LENGTH_SHORT).show();
        }
    }

    class FollowupAdapter extends RecyclerView.Adapter<FollowupAdapter.VH> {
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
            holder.tvTitle.setText(item.optString("user_name", ""));
            String time = item.optString("created_at", "");
            String content = item.optString("content_markdown", "");
            holder.tvDate.setText(time + (content.isEmpty() ? "" : ("\n" + content)));
            holder.itemView.setOnClickListener(null);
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
