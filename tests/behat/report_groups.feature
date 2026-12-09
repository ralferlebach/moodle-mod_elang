@mod @mod_elang
Feature: The attempt report keeps to the viewer's groups
  In order to keep learners' results within their groups
  As a teacher restricted to separate groups
  I can only see, filter, export, open and delete attempts of my own groups

  # These scenarios run without JavaScript on purpose: they edit the URL the way
  # a person typing in the address bar would, and they read export files as the
  # raw response, so they check the data that leaves the server, not a page
  # element that happens to hide it.

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Mara      | Manager  | manager1@example.com |
      | teacher1 | Tina      | Grouped  | teacher1@example.com |
      | teacher2 | Theo      | Ungrouped | teacher2@example.com |
      | student1 | Anna      | Alpha    | student1@example.com |
      | student2 | Bert      | Beta     | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | manager1 | C1     | editingteacher |
      | teacher1 | C1     | teacher        |
      | teacher2 | C1     | teacher        |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group 1 | C1     | G1       |
      | Group 2 | C1     | G2       |
    And the following "group members" exist:
      | user     | group |
      | teacher1 | G1    |
      | student1 | G1    |
      | student2 | G2    |
    And the following "activities" exist:
      | activity | course | name          | idnumber | groupmode |
      | elang    | C1     | Grouped elang | elang1   | 1         |
    And elang "Grouped elang" has version transcript "Le chat dort" gap "chat"
    And elang "Grouped elang" has a finished attempt by "student1" answering "chat"
    And elang "Grouped elang" has a finished attempt by "student2" answering "chat"

  Scenario: A teacher in no group sees no learner on the report
    Given I log in as "teacher2"
    When I open the elang "Grouped elang" report with ""
    Then I should see "You are not a member of any group whose attempts you may see in this activity"
    And I should not see "Anna Alpha"
    And I should not see "Bert Beta"
    And I should not see "Attempts shown"

  Scenario: A teacher in no group cannot widen the report through the URL
    Given I log in as "teacher2"
    When I open the elang "Grouped elang" report with "group=group:G2&fuser=user:student2"
    Then I should see "You are not a member of any group whose attempts you may see in this activity"
    And I should not see "Anna Alpha"
    And I should not see "Bert Beta"

  Scenario Outline: A teacher in no group gets no export
    Given I log in as "teacher2"
    When I open the elang "Grouped elang" report with "dataformat=<format>"
    # No file: the request lands back on the report, which says why.
    Then I should see "You are not a member of any group whose attempts you may see in this activity"
    And the elang report response should not contain "Anna"
    And the elang report response should not contain "Bert"

    Examples:
      | format |
      | csv    |
      | json   |
      | excel  |
      | ods    |

  Scenario: A teacher in no group cannot open an attempt by its id
    Given I log in as "teacher2"
    When I open the elang "Grouped elang" report with "attemptid=attempt:student1" and am refused without seeing "Anna"

  Scenario: A teacher in no group cannot delete an attempt by its id
    Given the following "permission overrides" exist:
      | capability               | permission | role    | contextlevel | reference |
      | mod/elang:deleteattempts | Allow      | teacher | Course       | C1        |
    And I log in as "teacher2"
    When I open the elang "Grouped elang" report with "action=delete&attemptid=attempt:student1" and am refused without seeing "Permanently delete"
    And I open the elang "Grouped elang" report with "action=delete&attemptid=attempt:student1&confirm=1" and am refused without seeing "Anna"
    And I log out
    And I log in as "manager1"
    And I open the elang "Grouped elang" report with ""
    Then I should see "Anna Alpha"

  Scenario: A grouped teacher sees only their own group, whatever the URL says
    Given I log in as "teacher1"
    When I open the elang "Grouped elang" report with ""
    Then I should see "Anna Alpha"
    And I should not see "Bert Beta"
    And I open the elang "Grouped elang" report with "fuser=user:student2"
    And I should not see "Bert Beta"
    And I open the elang "Grouped elang" report with "group=group:G2"
    And I should not see "Bert Beta"
    And I open the elang "Grouped elang" report with "attemptid=attempt:student2" and am refused without seeing "Bert"

  Scenario Outline: A grouped teacher's export holds their own group only
    Given I log in as "teacher1"
    When I open the elang "Grouped elang" report with "dataformat=<format>&fuser=<fuser>"
    Then the elang report response should contain "Anna Alpha"
    And the elang report response should not contain "Bert"

    Examples:
      | format | fuser         |
      | csv    | 0             |
      | json   | 0             |
      | csv    | user:student1 |

  Scenario Outline: A grouped teacher's spreadsheet export holds their own group only
    Given I log in as "teacher1"
    When I open the elang "Grouped elang" report with "dataformat=<format>"
    # The file itself is opened and its cells read: names live inside the
    # archive, not in the bytes on the wire.
    Then the elang report spreadsheet should contain "Anna Alpha"
    And the elang report spreadsheet should not contain "Bert Beta"

    Examples:
      | format |
      | excel  |
      | ods    |

  Scenario Outline: A teacher with access to all groups exports everyone as a spreadsheet
    Given I log in as "manager1"
    When I open the elang "Grouped elang" report with "dataformat=<format>"
    Then the elang report spreadsheet should contain "Anna Alpha"
    And the elang report spreadsheet should contain "Bert Beta"

    Examples:
      | format |
      | excel  |
      | ods    |

  Scenario: A grouped teacher's export is empty for a learner outside the group
    Given I log in as "teacher1"
    When I open the elang "Grouped elang" report with "dataformat=csv&fuser=user:student2"
    Then the elang report response should not contain "Bert"
    And the elang report response should not contain "Anna"
    # The header row is still there: an empty export, not an error.
    And the elang report response should contain "Attempt"

  Scenario Outline: A teacher with access to all groups still exports everyone
    Given I log in as "manager1"
    When I open the elang "Grouped elang" report with "dataformat=<format>"
    Then the elang report response should contain "Anna Alpha"
    And the elang report response should contain "Bert Beta"

    Examples:
      | format |
      | csv    |
      | json   |

  Scenario: Without group mode every teacher sees everyone
    Given the following "activities" exist:
      | activity | course | name         | idnumber | groupmode |
      | elang    | C1     | Shared elang | elang2   | 0         |
    And elang "Shared elang" has version transcript "Le chien dort" gap "chien"
    And elang "Shared elang" has a finished attempt by "student1" answering "chien"
    And elang "Shared elang" has a finished attempt by "student2" answering "chien"
    And I log in as "teacher2"
    When I open the elang "Shared elang" report with ""
    Then I should see "Anna Alpha"
    And I should see "Bert Beta"
    And I open the elang "Shared elang" report with "dataformat=csv"
    And the elang report response should contain "Anna Alpha"
    And the elang report response should contain "Bert Beta"
