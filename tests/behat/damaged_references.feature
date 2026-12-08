@mod @mod_elang
Feature: A damaged reference never shows another activity's content
  In order to keep each activity's exercise and solutions inside that activity
  As a site
  I need pages and exports to show nothing when a pointer or an attempt names another activity's version

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
      | Course 2 | C2        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Own elang | elang1   |
      | elang    | C2     | Elsewhere | elang2   |
    And elang "Own elang" publishes transcript "Le chat dort" gap "chat"
    And elang "Elsewhere" publishes transcript "Geheimnis aus Kurs zwei" gap "Geheimnis"

  # The damaged rows raise a developer diagnostic (debugging()), which PHPUnit
  # asserts (restore_integrity_test). These scenarios run with debugging off,
  # as a production site does, and check what a visitor actually receives.
  Scenario: A pointer to another activity's version publishes nothing, on the page and in every export format
    Given the following config values are set as admin:
      | debug        | 0 |
      | debugdisplay | 0 |
    And elang "Own elang" points at the published version of elang "Elsewhere"
    When I am on the "Own elang" "elang activity" page logged in as student1
    Then I should see "No exercise content has been published yet"
    And I should not see "Geheimnis"
    And I log out
    Given I am on the "Own elang" "elang activity" page logged in as teacher1
    When I send a GET request to "transcript.php" of elang "Own elang" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been refused with "This exercise has no published content yet."
    And the elang request response should not contain "Geheimnis"
    When I send a GET request to "transcript.php" of elang "Own elang" with "id={cmid}&format=pdf&solution=1" and no session key
    Then the elang request should have been refused with "This exercise has no published content yet."
    When I send a GET request to "transcript.php" of elang "Own elang" with "id={cmid}&format=docx&solution=1" and no session key
    Then the elang request should have been refused with "This exercise has no published content yet."
    When I send a GET request to "transcript.php" of elang "Own elang" with "id={cmid}&format=odt&solution=1" and no session key
    Then the elang request should have been refused with "This exercise has no published content yet."
    When I send a GET request to "transcript.php" of elang "Own elang" with "id={cmid}&format=txt" and no session key
    Then the elang request should have been refused with "This exercise has no published content yet."

  Scenario: The same exports work when the pointer is intact
    Given I am on the "Own elang" "elang activity" page logged in as teacher1
    When I send a GET request to "transcript.php" of elang "Own elang" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been carried out
    And the elang request response should contain "Le chat dort"
    And the elang request response should not contain "Geheimnis"

  Scenario: An attempt pinned to another activity's version shows nothing in the report
    Given the following config values are set as admin:
      | debug        | 0 |
      | debugdisplay | 0 |
    And elang "Own elang" has a finished attempt by "student1" answering "chat"
    And elang "Own elang" has an attempt by "student1" pinned to the published version of elang "Elsewhere"
    And I am on the "Own elang" "elang activity" page logged in as teacher1
    When I send a GET request to "report.php" of elang "Own elang" with "id={cmid}&attemptid={attempt:student1}" and no session key
    Then the elang request should have been refused with "Can't find data record in database table"
    And the elang request response should not contain "Geheimnis"
    When I send a GET request to "report.php" of elang "Own elang" with "id={cmid}&dataformat=csv" and no session key
    Then the elang request should have been carried out
    And the elang request response should not contain "Geheimnis"
