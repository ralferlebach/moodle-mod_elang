@mod @mod_elang
Feature: State-changing page actions accept only a POST with a valid session key
  In order to keep data safe from prefetchers, link scanners, reloads and forged requests
  As a site
  I need every page action that creates, deletes or migrates to refuse GET and missing or wrong session keys

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | teacher2 | Teacher   | Two      | teacher2@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | teacher        |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name       | idnumber |
      | elang    | C1     | Test elang | elang1   |
    And elang "Test elang" publishes transcript "Le chat dort" gap "chat"
    And elang "Test elang" has a finished attempt by "student1" answering "chat"

  Scenario: Deleting an attempt by GET is refused even with a valid session key
    Given I am on the "Test elang" "elang activity" page logged in as teacher1
    When I send a GET request to "report.php" of elang "Test elang" with "id={cmid}&action=delete&attemptid={attempt:student1}&confirm=1" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    And elang "Test elang" should have 1 attempt

  Scenario: Deleting an attempt by POST without or with a wrong session key is refused
    Given I am on the "Test elang" "elang activity" page logged in as teacher1
    When I send a POST request to "report.php" of elang "Test elang" with "id={cmid}&action=delete&attemptid={attempt:student1}&confirm=1" and no session key
    Then the elang request should have been refused with "A required parameter (sesskey) was missing"
    And elang "Test elang" should have 1 attempt
    When I send a POST request to "report.php" of elang "Test elang" with "id={cmid}&action=delete&attemptid={attempt:student1}&confirm=1" and an invalid session key
    Then the elang request should have been refused with "Your session has most likely timed out"
    And elang "Test elang" should have 1 attempt

  Scenario: Deleting an attempt needs the capability even with a valid POST
    Given I am on the "Test elang" "elang activity" page logged in as teacher2
    When I send a POST request to "report.php" of elang "Test elang" with "id={cmid}&action=delete&attemptid={attempt:student1}&confirm=1" and a valid session key
    Then the elang request should have been refused with "Sorry, but you do not currently have permissions to do that"
    And elang "Test elang" should have 1 attempt

  Scenario: The confirmation page only shows, and its button deletes
    Given I am on the "Test elang" "elang activity" page logged in as teacher1
    When I send a GET request to "report.php" of elang "Test elang" with "id={cmid}&action=delete&attemptid={attempt:student1}" and no session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 1 attempt
    When I send a POST request to "report.php" of elang "Test elang" with "id={cmid}&action=delete&attemptid={attempt:student1}&confirm=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 0 attempts

  Scenario: Opening the editor and the media page never creates a draft
    Given I am on the "Test elang" "elang activity" page logged in as teacher1
    And elang "Test elang" should have 0 drafts
    When I send a GET request to "edit.php" of elang "Test elang" with "id={cmid}" and no session key
    And I send a GET request to "media.php" of elang "Test elang" with "id={cmid}" and no session key
    And I send a GET request to "edit.php" of elang "Test elang" with "id={cmid}&createdraft=1" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    And elang "Test elang" should have 0 drafts
    When I send a POST request to "edit.php" of elang "Test elang" with "id={cmid}&createdraft=1" and an invalid session key
    Then the elang request should have been refused with "Your session has most likely timed out"
    And elang "Test elang" should have 0 drafts
    When I send a POST request to "edit.php" of elang "Test elang" with "id={cmid}&createdraft=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 1 draft

  Scenario: A teacher without the authoring capability cannot create a draft
    Given I am on the "Test elang" "elang activity" page logged in as teacher2
    When I send a POST request to "edit.php" of elang "Test elang" with "id={cmid}&createdraft=1" and a valid session key
    Then the elang request should have been refused with "Sorry, but you do not currently have permissions to do that"
    And elang "Test elang" should have 0 drafts

  Scenario: The version 1 migration starts only from its POST button
    Given I log in as "admin"
    And I am on site homepage
    When I send a GET request to "admin_migrate_v1.php" of elang "Test elang" with "action=migrate&confirm=1" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    And 0 elang version 1 migration tasks should be queued
    When I send a POST request to "admin_migrate_v1.php" of elang "Test elang" with "action=migrate&confirm=1" and no session key
    Then the elang request should have been refused with "A required parameter (sesskey) was missing"
    And 0 elang version 1 migration tasks should be queued
    When I send a GET request to "admin_migrate_v1.php" of elang "Test elang" with "action=approve&elangid={elangid}" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    When I send a POST request to "admin_migrate_v1.php" of elang "Test elang" with "action=migrate&confirm=1" and a valid session key
    Then the elang request should have been carried out
    And 1 elang version 1 migration task should be queued

  Scenario: The version 1 migration page is for administrators only
    Given I am on the "Test elang" "elang activity" page logged in as teacher1
    When I send a POST request to "admin_migrate_v1.php" of elang "Test elang" with "action=migrate&confirm=1" and a valid session key
    Then the elang request should have been refused with "Access denied"
    And 0 elang version 1 migration tasks should be queued

  Scenario: The editor offers a button that creates the draft
    Given elang "Test elang" has a draft medium
    And elang "Test elang" publishes transcript "Le chien dort" gap "chien"
    And I am on the "Test elang" "elang activity" page logged in as teacher1
    And elang "Test elang" should have 0 drafts
    When I select "Subtitles & gaps" from secondary navigation
    Then I should see "There is no draft to edit."
    And elang "Test elang" should have 0 drafts
    When I press "Create a new draft"
    Then elang "Test elang" should have 1 draft
    And I should not see "There is no draft to edit."

  Scenario: Saving the medium needs a POST with a valid session key and the authoring capability
    Given I am on the "Test elang" "elang activity" page logged in as teacher1
    # The form's submission marker in a GET only shows the form again.
    When I send a GET request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 0 drafts
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and no session key
    Then the elang request should have been refused with "A required parameter (sesskey) was missing"
    And elang "Test elang" should have 0 drafts
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and an invalid session key
    Then the elang request should have been refused with "Your session has most likely timed out"
    And elang "Test elang" should have 0 drafts
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 1 draft
    And elang "Test elang" draft medium should be "https://example.org/new.mp4"

  Scenario: A media form post without the full revision token saves nothing
    Given I am on the "Test elang" "elang activity" page logged in as teacher1
    # No token at all, then a negative revision: neither was issued by the
    # page, so media.php refuses them as a stale form before reading the
    # medium (#43). The issued token afterwards is accepted.
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 0 drafts
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=-1&publishedid={published}&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 0 drafts
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been carried out
    And elang "Test elang" should have 1 draft

  Scenario: Saving the medium is refused without the authoring capability
    Given I am on the "Test elang" "elang activity" page logged in as teacher2
    When I send a POST request to "media.php" of elang "Test elang" with "id={cmid}&_qf__mod_elang_form_media_form=1&versionid=0&revision=0&publishedid={published}&mediaurl=https://example.org/new.mp4&mediafiles=0&posterfiles=0&submitbutton=1" and a valid session key
    Then the elang request should have been refused with "Sorry, but you do not currently have permissions to do that"
    And elang "Test elang" should have 0 drafts

  Scenario: Verifying and approving a version 1 migration needs a POST, a valid session key and the reviewed digest
    Given the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Old elang | elang2   |
    And elang "Old elang" is a version 1 activity in state "migrated"
    And I log in as "admin"
    And I am on site homepage
    When I send a GET request to "admin_migrate_v1.php" of elang "Old elang" with "action=verify&elangid={elangid}" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    And elang "Old elang" should be in version 1 state "migrated"
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=verify&elangid={elangid}" and no session key
    Then the elang request should have been refused with "A required parameter (sesskey) was missing"
    And elang "Old elang" should be in version 1 state "migrated"
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=verify&elangid={elangid}" and a valid session key
    Then the elang request should have been carried out
    And elang "Old elang" should be in version 1 state "verified"
    When I send a GET request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest={digest}" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    And elang "Old elang" should be in version 1 state "verified"
    When I send a HEAD request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest={digest}" and a valid session key
    Then elang "Old elang" should be in version 1 state "verified"
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest={digest}" and no session key
    Then the elang request should have been refused with "A required parameter (sesskey) was missing"
    And elang "Old elang" should be in version 1 state "verified"
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest={digest}" and an invalid session key
    Then the elang request should have been refused with "Your session has most likely timed out"
    And elang "Old elang" should be in version 1 state "verified"
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest=0000" and a valid session key
    Then the elang request should have been refused with "has changed since it was verified, or it was never verified"
    And elang "Old elang" should be in version 1 state "verified"
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest={digest}" and a valid session key
    Then the elang request should have been carried out
    And elang "Old elang" should be in version 1 state "approved"

  Scenario: A native version 2 activity cannot be verified or approved as a version 1 migration
    Given I log in as "admin"
    And I am on site homepage
    When I send a POST request to "admin_migrate_v1.php" of elang "Test elang" with "action=verify&elangid={elangid}" and a valid session key
    Then the elang request should have been refused with "is not a migrated version 1 activity"
    When I send a POST request to "admin_migrate_v1.php" of elang "Test elang" with "action=approve&elangid={elangid}&digest=0000" and a valid session key
    Then the elang request should have been refused with "is not a migrated version 1 activity"
    And elang "Test elang" should be in version 1 state ""

  Scenario: Verifying and approving a version 1 migration is for administrators only
    Given the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Old elang | elang2   |
    And elang "Old elang" is a version 1 activity in state "verified"
    And I am on the "Old elang" "elang activity" page logged in as teacher1
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest={digest}" and a valid session key
    Then the elang request should have been refused with "Access denied"
    And elang "Old elang" should be in version 1 state "verified"
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=decommission&confirm=1" and a valid session key
    Then the elang request should have been refused with "Access denied"
    And removing the version 1 legacy data should not be approved

  Scenario: Approving the removal of the version 1 legacy data needs a POST, a valid session key and nothing blocking, and removes nothing itself
    Given the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Old elang | elang2   |
    And elang "Old elang" is a version 1 activity in state "verified"
    And I log in as "admin"
    And I am on site homepage
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=decommission&confirm=1" and a valid session key
    Then the elang request should have been carried out
    And removing the version 1 legacy data should not be approved
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=approve&elangid={elangid}&digest={digest}" and a valid session key
    And I send a GET request to "admin_migrate_v1.php" of elang "Old elang" with "action=decommission&confirm=1" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    And removing the version 1 legacy data should not be approved
    When I send a HEAD request to "admin_migrate_v1.php" of elang "Old elang" with "action=decommission&confirm=1" and a valid session key
    Then removing the version 1 legacy data should not be approved
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=decommission&confirm=1" and no session key
    Then the elang request should have been refused with "A required parameter (sesskey) was missing"
    And removing the version 1 legacy data should not be approved
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=decommission&confirm=1" and an invalid session key
    Then the elang request should have been refused with "Your session has most likely timed out"
    And removing the version 1 legacy data should not be approved
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=decommission&confirm=1" and a valid session key
    Then the elang request should have been carried out
    And removing the version 1 legacy data should be approved
    When I send a GET request to "admin_migrate_v1.php" of elang "Old elang" with "action=revokedecommission" and a valid session key
    Then the elang request should have been refused with "This action can only be carried out with its button on the page."
    And removing the version 1 legacy data should be approved
    When I send a POST request to "admin_migrate_v1.php" of elang "Old elang" with "action=revokedecommission" and a valid session key
    Then the elang request should have been carried out
    And removing the version 1 legacy data should not be approved

  Scenario: An administrator verifies, approves and approves the removal with the buttons on the page
    Given the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Old elang | elang2   |
    And elang "Old elang" is a version 1 activity in state "migrated"
    And I log in as "admin"
    And I am on the elang version 1 migration page
    When I press "Verify"
    Then I should see "has been verified"
    And I should see "Verified: the migrated data matches the version 1 source with no discrepancies."
    When I press "Approve this migration"
    Then I should see "has been marked as approved"
    And elang "Old elang" should be in version 1 state "approved"
    And I should see "Every version 1 activity has been migrated and approved."
    When I press "Approve removing the version 1 legacy data"
    And I press "Continue"
    Then I should see "It will be carried out by the next upgrade of this plugin."
    And removing the version 1 legacy data should be approved
