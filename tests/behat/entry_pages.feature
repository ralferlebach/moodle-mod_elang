@mod @mod_elang @mod_elang_entry
Feature: The plugin's pages refuse what a request may not do and take every documented path
  In order to rely on the pages, not only on the services behind them
  As a teacher, a learner and an administrator
  I need the course index, the site settings, the transcript, media and report pages to refuse, fall back and redirect as documented

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | teacher2 | Teacher   | Two      | teacher2@example.com |
      | student1 | Student   | One      | student1@example.com |
      | manager1 | Manager   | One      | manager1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format |
      | Course 1 | C1        | weeks  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: The course index lists the activities by the course format's sections and dims hidden ones
    Given the following "courses" exist:
      | fullname | shortname | format |
      | Course 2 | C2        | topics |
      | Course 3 | C3        | social |
      | Course 4 | C4        | topics |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C2     | editingteacher |
      | teacher1 | C3     | editingteacher |
      | teacher1 | C4     | editingteacher |
    And the following "activities" exist:
      | activity | course | name        | idnumber | visible |
      | elang    | C1     | Shown task  | elang1   | 1       |
      | elang    | C1     | Hidden task | elang2   | 0       |
      | elang    | C2     | Topic task  | elang3   | 1       |
      | elang    | C3     | Social task | elang4   | 1       |
    And I log in as "teacher1"
    When I am on the elang index page of course "C1"
    Then I should see "Video dictations"
    And "Week" "text" should exist in the ".mod_index thead" "css_element"
    And "Shown task" "link" should exist in the ".mod_index" "css_element"
    And "Hidden task" "link" should exist in the ".mod_index" "css_element"
    And "a.dimmed" "css_element" should exist in the ".mod_index" "css_element"
    When I am on the elang index page of course "C2"
    Then "Topic" "text" should exist in the ".mod_index thead" "css_element"
    And "Topic task" "link" should exist in the ".mod_index" "css_element"
    And "a.dimmed" "css_element" should not exist in the ".mod_index" "css_element"
    When I am on the elang index page of course "C3"
    Then "Social task" "link" should exist in the ".mod_index" "css_element"
    And "Week" "text" should not exist in the ".mod_index" "css_element"
    And "Topic" "text" should not exist in the ".mod_index" "css_element"
    When I am on the elang index page of course "C4"
    Then I should see "There are no video dictations in this course."
    And ".mod_index" "css_element" should not exist

  Scenario: The site settings are an administrator's, and the migration page is not a manager's
    Given the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "activities" exist:
      | activity | course | name       | idnumber |
      | elang    | C1     | Test elang | elang1   |
    And I log in as "admin"
    When I visit "/admin/settings.php?section=modsettingelang"
    Then I should see "Allowed content languages"
    And I should see "Ask before embedding YouTube or Vimeo"
    And the field "Ask before embedding YouTube or Vimeo" matches value "1"
    And I log out
    # A manager has site administration rights, but not moodle/site:config,
    # which the migration page requires.
    When I log in as "manager1"
    And I send a GET request to "admin_migrate_v1.php" of elang "Test elang" with "" and no session key
    Then the elang request should have been refused with "Access denied"

  Scenario: A learner gets no transcript when the activity offers neither the worksheet nor the solution
    Given the following "activities" exist:
      | activity | course | name        | idnumber | allowtranscriptdownload | solutionavailability |
      | elang    | C1     | Closed task | elang1   | 0                       | never                |
    And elang "Closed task" publishes transcript "Le chat dort" gap "chat"
    And I am on the "Closed task" "elang activity" page logged in as student1
    When I send a GET request to "transcript.php" of elang "Closed task" with "id={cmid}" and no session key
    Then the elang request should have been refused with "There is no transcript available for you to download in this activity."
    When I send a GET request to "transcript.php" of elang "Closed task" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been refused with "There is no transcript available for you to download in this activity."
    And the elang request response should not contain "Le chat dort"

  Scenario: Where only the solution is released, the worksheet is still refused
    Given the following "activities" exist:
      | activity | course | name          | idnumber | allowtranscriptdownload | solutionavailability |
      | elang    | C1     | Solution task | elang1   | 0                       | always               |
    And elang "Solution task" publishes transcript "Le chat dort" gap "chat"
    And I am on the "Solution task" "elang activity" page logged in as student1
    When I send a GET request to "transcript.php" of elang "Solution task" with "id={cmid}&format=txt" and no session key
    Then the elang request should have been refused with "There is no transcript available for you to download in this activity."
    When I send a GET request to "transcript.php" of elang "Solution task" with "id={cmid}&format=txt&solution=1" and no session key
    Then the elang request should have been carried out
    And the elang request response should contain "Le chat dort"

  Scenario: Cancelling the media form changes nothing, and a form without a source address stores no medium
    Given the following "activities" exist:
      | activity | course | name       | idnumber |
      | elang    | C1     | Test elang | elang1   |
    And I am on the "Test elang" "elang activity" page logged in as teacher1
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediaurl=https://example.org/never.mp4&cancel=Cancel" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 0 drafts
    # No mediaurl field at all and an empty upload area: the form is read as
    # an upload without a file, which leaves the draft without a medium.
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediafiles=0&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 1 draft
    And elang "Test elang" draft medium should be ""

  Scenario: Another user's upload area is refused on the media page
    Given the following "activities" exist:
      | activity | course | name       | idnumber |
      | elang    | C1     | Test elang | elang1   |
    And elang "Test elang" publishes transcript "Le chat dort" gap "chat"
    And elang "Test elang" has a media file "clip.mp4"
    # Opening the media page copies the stored file into teacher2's own upload area.
    And I am on the "Test elang" "elang activity" page logged in as teacher2
    And I select "Media" from secondary navigation
    And I log out
    And I am on the "Test elang" "elang activity" page logged in as teacher1
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediaurl=&mediafiles={draft:teacher2}&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been refused with "The upload area does not belong to you. Upload the file again."

  Scenario: Every report filter and the sort order travel in the URL, and a filter request with missing fields shows everything
    Given the following "activities" exist:
      | activity | course | name       | idnumber |
      | elang    | C1     | Test elang | elang1   |
    And elang "Test elang" publishes transcript "Le chat dort" gap "chat"
    And elang "Test elang" has a finished attempt by "student1" answering "chat"
    And I log in as "teacher1"
    When I open the elang "Test elang" report with "fuser=user:student1&fstate=finished&ffrom=1000000000&fto=4000000000&fattempt=1&tsort=score&tdir=ASC"
    Then I should see "Student One"
    And the field "State" matches value "Finished"
    And the field "Attempt number" matches value "1"
    And "Clear filters" "link" should exist
    When I send a GET request to "report.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_report_filter_form=1&applyfilters=1" and a valid session key
    Then the elang request should have been carried out
    And the elang request response should contain "report.php?id="
    And the elang request response should not contain "fstate"
    And the elang request response should not contain "fuser"

  Scenario: An attempt whose learner record is gone still opens, showing the stored user id
    Given the following "activities" exist:
      | activity | course | name       | idnumber |
      | elang    | C1     | Test elang | elang1   |
    And elang "Test elang" publishes transcript "Le chat dort" gap "chat"
    And elang "Test elang" has a finished attempt by "student1" answering "chat"
    And the newest attempt at elang "Test elang" belongs to a learner whose user record is gone
    And I log in as "teacher1"
    When I open the newest attempt at elang "Test elang" in the report
    Then I should not see "Student One"
    And I should see "chat"
