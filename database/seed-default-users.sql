INSERT INTO users (username, password_hash, name)
VALUES
  ('admin', '$2y$12$TzsFbpT1HTXLaypq6HXEbueFN4DjkaS3etTX9lYChs7RFoYFF5uV.', 'ผู้ดูแลระบบ (Admin)'),
  ('user1', '$2y$12$TzsFbpT1HTXLaypq6HXEbueFN4DjkaS3etTX9lYChs7RFoYFF5uV.', 'ผู้ใช้งานทั่วไป 1 (User 1)'),
  ('user2', '$2y$12$TzsFbpT1HTXLaypq6HXEbueFN4DjkaS3etTX9lYChs7RFoYFF5uV.', 'ผู้ใช้งานทั่วไป 2 (User 2)')
ON DUPLICATE KEY UPDATE
  name = VALUES(name);
