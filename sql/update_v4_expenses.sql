-- Only needed if the Daily Expenses page says it could not create the table automatically.
-- (If your tables start with tcms_, write tcms_expenses.)
CREATE TABLE IF NOT EXISTS expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  spent_on DATE NOT NULL,
  category VARCHAR(60) NULL,
  title VARCHAR(200) NOT NULL,
  title_sd VARCHAR(255) NULL,
  amount DECIMAL(12,2) NOT NULL,
  paid_by VARCHAR(120) NOT NULL,
  method VARCHAR(30) NULL,
  institute_id INT NULL,
  remarks VARCHAR(255) NULL,
  created_by INT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_spent (spent_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;