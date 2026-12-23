@mod @mod_elang
Feature: The solution is released for the exported version only, and graded use can wait for the last attempt
  In order to keep a graded activity meaningful while practice stays open
  As a teacher
  I need the solution bound to the version it belongs to, an attempt limit the server enforces, and a warning when the settings let learners raise their grade with the solution

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: Practice — the solution after a finished attempt, and trying again stays possible
    Given the following "activities" exist:
      | activity | course | name          | idnumber | grade | solutionavailability | attemptlimit | allowtranscriptdownload |
      | elang    | C1     | Practice task | elang1   | 0     | aftersubmission      | 0            | 1                       |
    And elang "Practice task" publishes transcript "Le chat dort" gap "chat"
    And I am on the "Practice task" "elang activity" page logged in as student1
    When I send a GET request to "transcript.php" of elang "Practice task" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been refused with "The full transcript with answers is not available to you in this activity."
    Given elang "Practice task" has a finished attempt by "student1" answering "chat"
    When I send a GET request to "transcript.php" of elang "Practice task" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been carried out
    And the elang request response should contain "Le chat dort"
    When I am on the "Practice task" "elang activity" page
    Then I should not see "attempts allowed for this activity"
    And I log out
    And I am on the "Practice task" "elang activity" page logged in as teacher1
    And I should not see "they can raise their grade with the solution at hand"

  Scenario Outline: A finished attempt at an earlier version opens nothing of the new one, in every format
    Given the following "activities" exist:
      | activity | course | name        | idnumber | solutionavailability | allowtranscriptdownload |
      | elang    | C1     | Versioned   | elang1   | aftersubmission      | 1                       |
    And elang "Versioned" publishes transcript "Le chat dort" gap "chat"
    And elang "Versioned" has a finished attempt by "student1" answering "chat"
    And elang "Versioned" publishes transcript "Le chien dort" gap "chien"
    And I am on the "Versioned" "elang activity" page logged in as student1
    When I send a GET request to "transcript.php" of elang "Versioned" with "id={cmid}&format=<format>&solution=1" and no session key
    Then the elang request should have been refused with "The full transcript with answers is not available to you in this activity."
    Given elang "Versioned" has a finished attempt by "student1" answering "chien"
    When I send a GET request to "transcript.php" of elang "Versioned" with "id={cmid}&format=<format>&solution=1" and no session key
    Then the elang request should have been carried out

    Examples:
      | format |
      | pdf    |
      | txt    |
      | docx   |
      | odt    |

  Scenario: Graded — the solution waits for the last allowed attempt, and no attempt can follow it
    Given the following "activities" exist:
      | activity | course | name        | idnumber | grade | solutionavailability | solutionrelease | attemptlimit | allowtranscriptdownload |
      | elang    | C1     | Graded task | elang1   | 100   | aftersubmission      | final           | 2            | 1                       |
    And elang "Graded task" publishes transcript "Le chat dort" gap "chat"
    And elang "Graded task" has a finished attempt by "student1" answering "chien"
    And I am on the "Graded task" "elang activity" page logged in as student1
    When I send a GET request to "transcript.php" of elang "Graded task" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been refused with "The full transcript with answers is not available to you in this activity."
    And I should not see "attempts allowed for this activity"
    Given elang "Graded task" has a finished attempt by "student1" answering "chat"
    When I am on the "Graded task" "elang activity" page
    Then I should see "You have used all attempts allowed for this activity (maximum: 2)."
    When I send a GET request to "transcript.php" of elang "Graded task" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been carried out
    And elang "Graded task" should have 2 attempts
    And I log out
    And I am on the "Graded task" "elang activity" page logged in as teacher1
    And I should not see "they can raise their grade with the solution at hand"

  Scenario: Teachers are warned when a graded activity hands out the solution while attempts remain
    Given the following "activities" exist:
      | activity | course | name       | idnumber | grade | solutionavailability | attemptlimit |
      | elang    | C1     | Risky task | elang1   | 100   | aftersubmission      | 0            |
    And elang "Risky task" publishes transcript "Le chat dort" gap "chat"
    When I am on the "Risky task" "elang activity" page logged in as teacher1
    Then I should see "they can raise their grade with the solution at hand"
    And I log out
    And I am on the "Risky task" "elang activity" page logged in as student1
    And I should not see "they can raise their grade with the solution at hand"

  Scenario: The settings refuse a release after the last attempt without a limit
    Given the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Some task | elang1   |
    And I am on the "Some task" "elang activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | Full transcript with answers for learners | After the attempt is finished |
      | Release the solution after                | The last allowed attempt      |
      | Attempts allowed                          | Unlimited                     |
    And I press "Save and display"
    Then I should see "The solution can only wait for the last attempt when the number of attempts is limited."
    When I set the following fields to these values:
      | Attempts allowed | 3 |
    And I press "Save and display"
    Then I should not see "The solution can only wait for the last attempt"

  Scenario: The settings form warns by the same rule as the activity page, also for "Any time" with "the last allowed attempt" still selected
    Given the following "activities" exist:
      | activity | course | name       | idnumber | grade | solutionavailability | solutionrelease | attemptlimit |
      | elang    | C1     | Exam task  | elang1   | 100   | aftersubmission      | final           | 3            |
      | elang    | C1     | Drill task | elang2   | 0     | always               | finished        | 0            |
    When I am on the "Exam task" "elang activity editing" page logged in as teacher1
    Then I should not see "they can raise their grade with the solution at hand"
    When I set the following fields to these values:
      | Full transcript with answers for learners | Any time |
    And I press "Save and return to course"
    And I am on the "Exam task" "elang activity" page
    Then I should see "they can raise their grade with the solution at hand"
    When I am on the "Exam task" "elang activity editing" page
    Then I should see "they can raise their grade with the solution at hand"
    When I set the following fields to these values:
      | Full transcript with answers for learners | After the attempt is finished |
    And I press "Save and display"
    Then I should not see "they can raise their grade with the solution at hand"
    When I am on the "Drill task" "elang activity editing" page
    Then I should not see "they can raise their grade with the solution at hand"
