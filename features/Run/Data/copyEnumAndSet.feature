@mysql
Feature:
  In order to have the same schema as the source database
  As a user
  I want ENUM and SET columns to keep their type on the target database

  Scenario: ENUM and SET columns are copied with their original definition
    Given there is a source database
    And the source database executes:
    """
    CREATE TABLE orders (
      id INT NOT NULL PRIMARY KEY,
      status ENUM('new','paid','it''s done') CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT 'new' COMMENT 'order status',
      tags SET('a','b','c') NULL,
      kind ENUM('x','y') NOT NULL
    ) DEFAULT CHARSET=utf8mb4
    """
    And the table orders contains following data:
      | id | status    | tags | kind |
      | 1  | new       | a,c  | x    |
      | 2  | it's done |      | y    |
    And there is an empty target database
    And the task queue is empty
    And the config test.yaml contains:
    """
    tables:
      orders: ~
    """
    When I run "run" command with input:
      | --chunk-size | 1000      |
      | --file       | test.yaml |
      | --dont-wait  | true      |
    And worker processes 1 task
    And I run "finish" command with input:
      | --file | test.yaml |
    Then the command should exit with code 0
    And the table orders in target database should have column definitions:
      | name   | type                            | nullable | default | collation   | comment      |
      | status | enum('new','paid','it''s done') | NO       | new     | utf8mb4_bin | order status |
      | tags   | set('a','b','c')                | YES      |         | *           |              |
      | kind   | enum('x','y')                   | NO       |         | *           |              |
    And the table orders in target database should contain rows:
      | id | status    | tags | kind |
      | 1  | new       | a,c  | x    |
      | 2  | it's done |      | y    |
