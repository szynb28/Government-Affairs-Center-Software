package com.example.govapp;

import android.content.Intent;
import android.os.Bundle;
import android.widget.Button;
import android.widget.EditText;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONObject;

public class LoginActivity extends AppCompatActivity {

    private EditText etUsername;
    private EditText etPassword;
    private Button btnLogin;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_login);

        etUsername = findViewById(R.id.etUsername);
        etPassword = findViewById(R.id.etPassword);
        btnLogin = findViewById(R.id.btnLogin);

        btnLogin.setOnClickListener(v -> login());
    }

    private void login() {
        String username = etUsername.getText().toString().trim();
        String password = etPassword.getText().toString().trim();

        if (username.isEmpty() || password.isEmpty()) {
            Toast.makeText(this, "请输入用户名和密码", Toast.LENGTH_SHORT).show();
            return;
        }

        btnLogin.setEnabled(false);
        try {
            JSONObject body = new JSONObject();
            body.put("username", username);
            body.put("password", password);

            NetworkUtils.post(this, "login", body, new NetworkUtils.Callback() {
                @Override
                public void onSuccess(String response) {
                    btnLogin.setEnabled(true);
                    try {
                        JSONObject res = new JSONObject(response);
                        if (res.optInt("code") == 0) {
                            JSONObject data = res.optJSONObject("data");
                            if (data != null) {
                                NetworkUtils.saveUser(
                                        LoginActivity.this,
                                        data.optInt("id", 0),
                                        data.optString("username", "")
                                );
                            }
                            Toast.makeText(LoginActivity.this, "登录成功", Toast.LENGTH_SHORT).show();
                            startActivity(new Intent(LoginActivity.this, HomeActivity.class));
                            finish();
                        } else {
                            Toast.makeText(LoginActivity.this, res.optString("msg", "登录失败"), Toast.LENGTH_SHORT).show();
                        }
                    } catch (Exception e) {
                        onError("解析错误: " + e.getMessage());
                    }
                }

                @Override
                public void onError(String error) {
                    btnLogin.setEnabled(true);
                    Toast.makeText(LoginActivity.this, error, Toast.LENGTH_SHORT).show();
                }
            });
        } catch (Exception e) {
            btnLogin.setEnabled(true);
            e.printStackTrace();
        }
    }
}
