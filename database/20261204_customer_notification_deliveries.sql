CREATE TABLE IF NOT EXISTS customer_notification_deliveries (
 delivery_key CHAR(64) PRIMARY KEY,
 event VARCHAR(60) NOT NULL,
 channel VARCHAR(12) NOT NULL,
 schedule_id INT NOT NULL,
 created_at DATETIME NOT NULL,
 status VARCHAR(20) NOT NULL,
 INDEX schedule_event (schedule_id,event)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
