@mysql
Feature:
  In order to copy any MySQL schema safely
  As a user
  I want auto increments carried over and reserved-word names to work

  Scenario: Auto increment is set from the matching source table only, with reserved-word names
    Given there is a source database
    # "order" and "rank" are reserved words. "user_roles" and "userAroles" are both matched by
    # LIKE 'user_roles', and "userAroles" sorts first, so a LIKE lookup would pick the wrong table.
    And the source database executes:
    """
    CREATE TABLE `order` (
      `rank` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
      `group` VARCHAR(32) NOT NULL
    ) AUTO_INCREMENT = 1;
    CREATE TABLE user_roles (
      id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(32) NOT NULL
    ) AUTO_INCREMENT = 100;
    CREATE TABLE userAroles (
      id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(32) NOT NULL
    ) AUTO_INCREMENT = 5000;
    INSERT INTO `order` (`group`) VALUES ('a'), ('b'), ('c'), ('d'), ('e');
    INSERT INTO user_roles (name) VALUES ('admin'), ('editor');
    INSERT INTO userAroles (name) VALUES ('viewer');
    """
    And there is an empty target database
    And the task queue is empty
    And the config test.yaml contains:
    """
    tables:
      order:
        columns:
          group: { maskStrategy: "starify", options: { length: 3 } }
      user_roles: ~
      userAroles: ~
    """
    When I run "run" command with input:
      | --chunk-size | 2         |
      | --file       | test.yaml |
      | --dont-wait  | true      |
    Then I should see "5 chunks have been added to queue" in command's output
    When worker processes 5 tasks
    And I run "finish" command with input:
      | --file | test.yaml |
    Then the command should exit with code 0
    And the table order in target database should have 5 rows
    And the table order in target database should contain rows:
      | rank | group |
      | 1    | ***   |
      | 5    | ***   |
    And the table user_roles in target database should have 2 rows
    And the table userAroles in target database should have 1 rows
    # Source next values: order 6, user_roles 102, userAroles 5001; target gets +10%, rounded down.
    And the table order in target database should have auto increment 6
    And the table user_roles in target database should have auto increment 112
    And the table userAroles in target database should have auto increment 5501
