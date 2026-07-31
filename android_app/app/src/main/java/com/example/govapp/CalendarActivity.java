package com.example.govapp;

import android.app.AlertDialog;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.CalendarView;
import android.widget.EditText;
import android.widget.TextView;
import android.widget.Toast;

import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.List;
import java.util.Locale;

public class CalendarActivity extends AppCompatActivity {
    private final SimpleDateFormat dayFormat = new SimpleDateFormat("yyyy-MM-dd", Locale.getDefault());
    private String selectedDay;
    private ListAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_calendar);

        findViewById(R.id.btnBack).setOnClickListener(v -> finish());

        RecyclerView recyclerView = findViewById(R.id.recyclerView);
        recyclerView.setLayoutManager(new LinearLayoutManager(this));
        adapter = new ListAdapter();
        recyclerView.setAdapter(adapter);

        CalendarView calendarView = findViewById(R.id.calendarView);
        selectedDay = dayFormat.format(System.currentTimeMillis());
        String presetDay = getIntent().getStringExtra("selected_day");
        if (presetDay != null && presetDay.length() == 10) {
            selectedDay = presetDay;
            try {
                java.util.Date d = dayFormat.parse(presetDay);
                if (d != null) {
                    calendarView.setDate(d.getTime(), false, true);
                }
            } catch (Exception e) {
            }
        }
        calendarView.setOnDateChangeListener((view, year, month, dayOfMonth) -> {
            Calendar c = Calendar.getInstance();
            c.set(Calendar.YEAR, year);
            c.set(Calendar.MONTH, month);
            c.set(Calendar.DAY_OF_MONTH, dayOfMonth);
            selectedDay = dayFormat.format(c.getTime());
            loadDayEvents();
        });

        findViewById(R.id.fabAdd).setOnClickListener(v -> showCreateDialog());

        loadDayEvents();
    }

    private void loadDayEvents() {
        String action = "calendar&start=" + selectedDay + "&end=" + selectedDay;
        NetworkUtils.get(this, action, new NetworkUtils.Callback() {
            @Override
            public void onSuccess(String response) {
                try {
                    JSONObject res = new JSONObject(response);
                    if (res.optInt("code") != 0) {
                        Toast.makeText(CalendarActivity.this, res.optString("msg", "加载失败"), Toast.LENGTH_SHORT).show();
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
                    Toast.makeText(CalendarActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onError(String error) {
                Toast.makeText(CalendarActivity.this, error, Toast.LENGTH_SHORT).show();
            }
        });
    }

    private void showCreateDialog() {
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_calendar, null, false);
        EditText etTitle = view.findViewById(R.id.etTitle);
        EditText etStart = view.findViewById(R.id.etStartTime);
        EditText etEnd = view.findViewById(R.id.etEndTime);
        EditText etLocation = view.findViewById(R.id.etLocation);
        EditText etDesc = view.findViewById(R.id.etDescription);

        etStart.setText("09:00");
        etEnd.setText("10:00");

        new AlertDialog.Builder(this)
                .setTitle("新增日程(" + selectedDay + ")")
                .setView(view)
                .setPositiveButton("保存", (d, w) -> {
                    String title = etTitle.getText().toString().trim();
                    String start = etStart.getText().toString().trim();
                    String end = etEnd.getText().toString().trim();
                    String location = etLocation.getText().toString().trim();
                    String desc = etDesc.getText().toString().trim();
                    createEvent(title, start, end, location, desc);
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void createEvent(String title, String startHHmm, String endHHmm, String location, String desc) {
        if (title.isEmpty() || startHHmm.isEmpty()) {
            Toast.makeText(this, "标题和开始时间不能为空", Toast.LENGTH_SHORT).show();
            return;
        }
        String startTime = selectedDay + " " + startHHmm + ":00";
        String endTime = endHHmm.isEmpty() ? "" : (selectedDay + " " + endHHmm + ":00");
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
                            Toast.makeText(CalendarActivity.this, "保存成功", Toast.LENGTH_SHORT).show();
                            loadDayEvents();
                        } else {
                            Toast.makeText(CalendarActivity.this, res.optString("msg", "保存失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(CalendarActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(CalendarActivity.this, error, Toast.LENGTH_SHORT).show();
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
            String start = item.optString("start_time", "");
            String end = item.optString("end_time", "");
            holder.tvDate.setText(end == null || end.isEmpty() ? start : (start + " - " + end));
            holder.itemView.setOnClickListener(v -> {
                showEditDialog(item);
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

    private void showEditDialog(JSONObject item) {
        int id = item.optInt("id", 0);
        if (id <= 0) return;
        View view = LayoutInflater.from(this).inflate(R.layout.dialog_create_calendar, null, false);
        EditText etTitle = view.findViewById(R.id.etTitle);
        EditText etStart = view.findViewById(R.id.etStartTime);
        EditText etEnd = view.findViewById(R.id.etEndTime);
        EditText etLocation = view.findViewById(R.id.etLocation);
        EditText etDesc = view.findViewById(R.id.etDescription);

        etTitle.setText(item.optString("title", ""));
        String startTime = item.optString("start_time", "");
        String endTime = item.optString("end_time", "");
        etStart.setText(extractHHmm(startTime));
        etEnd.setText(extractHHmm(endTime));
        etLocation.setText(item.optString("location", ""));
        etDesc.setText(item.optString("description", ""));

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("编辑日程(" + selectedDay + ")")
                .setView(view)
                .setPositiveButton("保存", null)
                .setNegativeButton("取消", null)
                .setNeutralButton("删除", null)
                .show();

        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String title = etTitle.getText().toString().trim();
            String start = etStart.getText().toString().trim();
            String end = etEnd.getText().toString().trim();
            String location = etLocation.getText().toString().trim();
            String desc = etDesc.getText().toString().trim();
            updateEvent(id, title, start, end, location, desc, dialog);
        });

        dialog.getButton(AlertDialog.BUTTON_NEUTRAL).setOnClickListener(v -> {
            new AlertDialog.Builder(this)
                    .setTitle("确认删除")
                    .setMessage("删除后不可恢复，确定删除该日程？")
                    .setPositiveButton("删除", (d2, w2) -> deleteEvent(id))
                    .setNegativeButton("取消", null)
                    .show();
        });
    }

    private String extractHHmm(String dateTime) {
        if (dateTime == null) return "";
        int idx = dateTime.indexOf(' ');
        if (idx < 0 || idx + 1 >= dateTime.length()) return "";
        String t = dateTime.substring(idx + 1);
        if (t.length() >= 5) return t.substring(0, 5);
        return t;
    }

    private void updateEvent(int id, String title, String startHHmm, String endHHmm, String location, String desc, AlertDialog dialog) {
        if (title.isEmpty() || startHHmm.isEmpty()) {
            Toast.makeText(this, "标题和开始时间不能为空", Toast.LENGTH_SHORT).show();
            return;
        }
        String startTime = selectedDay + " " + startHHmm + ":00";
        String endTime = endHHmm.isEmpty() ? "" : (selectedDay + " " + endHHmm + ":00");
        try {
            JSONObject body = new JSONObject();
            body.put("id", id);
            body.put("title", title);
            body.put("start_time", startTime);
            body.put("end_time", endTime);
            body.put("location", location);
            body.put("description", desc);

            NetworkUtils.post(this, "update_calendar_event", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(CalendarActivity.this, "已保存", Toast.LENGTH_SHORT).show();
                            dialog.dismiss();
                            loadDayEvents();
                        } else {
                            Toast.makeText(CalendarActivity.this, res.optString("msg", "保存失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(CalendarActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(CalendarActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "保存失败", Toast.LENGTH_SHORT).show();
        }
    }

    private void deleteEvent(int id) {
        try {
            JSONObject body = new JSONObject();
            body.put("id", id);
            NetworkUtils.post(this, "delete_calendar_event", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            Toast.makeText(CalendarActivity.this, "已删除", Toast.LENGTH_SHORT).show();
                            loadDayEvents();
                        } else {
                            Toast.makeText(CalendarActivity.this, res.optString("msg", "删除失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        Toast.makeText(CalendarActivity.this, "解析失败", Toast.LENGTH_SHORT).show();
                    }
                }

                @Override
                public void onError(String error) {
                    Toast.makeText(CalendarActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            Toast.makeText(this, "删除失败", Toast.LENGTH_SHORT).show();
        }
    }
}
