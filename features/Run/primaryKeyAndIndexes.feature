Feature:
  In order to load data quickly but still end up with the source's keys
  As a user
  I want the primary key created before data is copied and the other indexes recreated by finish

  Scenario: Primary key exists during the copy, other indexes are only recreated by finish
    Given there is a source database
    And there is a table users with following columns:
      | name  | type    | length | index   |
      | id    | integer |        | primary |
      | email | string  | 64     | unique  |
      | name  | string  | 64     | index   |
      | desc  | string  | 128    |         |
    And there is a table notes with following columns:
      | name | type    | length | index |
      | body | string  | 64     | index |
    And the table users contains following data:
      | id | email      | name   | desc   |
      | 1  | ex1@tsh.io | name 1 | desc 1 |
      | 2  | ex2@tsh.io | name 2 | desc 2 |
      | 3  | ex3@tsh.io | name 3 | desc 3 |
      | 4  | ex4@tsh.io | name 4 | desc 4 |
    And the table notes contains following data:
      | body   |
      | note 1 |
    And there is an empty target database
    And the task queue is empty
    And the config test.yaml contains:
    """
    tables:
      users:
        columns:
          email: { maskStrategy: "faker" }
      notes: ~
    """
    When I run "run" command with input:
      | --chunk-size | 2         |
      | --file       | test.yaml |
      | --dont-wait  | true      |
    Then the command should exit with code 0
    And the table users in target database should have indexes:
      | type    | columns |
      | primary | id      |
    And the table notes in target database should have no indexes
    When worker processes 3 tasks
    And I run "finish" command with input:
      | --file | test.yaml |
    Then I should see 'Data moved, constraints and indexes recreated.' in command's output
    And the table users in target database should have 4 rows
    And the table users in target database should have indexes:
      | type    | columns |
      | primary | id      |
      | unique  | email   |
      | index   | name    |
    And the table notes in target database should have indexes:
      | type  | columns |
      | index | body    |
