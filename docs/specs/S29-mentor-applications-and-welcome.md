# S29 Mentor applications (3 places) and the thank-you after sign-up

Agreed on 22 Dec 2026: three places, not five, because mentors are scarce and spare applications fill their inboxes.

- **Three places:** a student team may have up to 3 applications that wait for a mentor (`open` or `question`). A waitlist place does not use one, so a waitlist never holds the team back.
- **Mentor says no:** the reason and note always go to the student by email, as well as in the app (`Notifier::send(..., alwaysEmail: true)`, which still respects an unsubscribe). The message has an "Apply to another mentor" button, and the place frees up straight away.
- **Mentor does not reply within 7 days:**
  - the application lapses (the daily `mentorship:lapse-requests` command) and the place frees up;
  - the student gets an email, and the mentor is told.
  - So a silent mentor can never lock a student out.
- **Mentor says yes:** the team's other applications close (`closed_reason = matched`). Those mentors are told, see them under "Closed in the last 30 days: nothing to do" in their inbox, and cannot act on them (409).
- **Mentors for you:**
  - "Your applications" shows "2 of 3 places used", each application with its days left and a Withdraw button, and what happens on a yes, a no or no reply;
  - the "Your idea" card stacks on phones.
- **Thank-you after sign-up:** the first page after the phone and email are confirmed shows "Thank you for joining Grassroots Enterprise, <name>!" with the next step for the role:
  - students: choose up to 3 mentors;
  - roles HQ checks: finish the Verified member steps;
  - everyone else: start from the menu.
