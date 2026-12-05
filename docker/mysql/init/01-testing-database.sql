-- Base dédiée aux tests Pest (vidée à chaque test par RefreshDatabase)
CREATE DATABASE IF NOT EXISTS billetterie_testing;
GRANT ALL PRIVILEGES ON billetterie_testing.* TO 'billetterie'@'%';
FLUSH PRIVILEGES;
