# S27 Campuses, campus ambassadors, sponsors and an easier sign-up

## Why
- Campus ambassadors were added by a chapter admin, any number per chapter, and there was no list of campuses.
- Sponsors (departments, SETAs, companies, foundations) could not sign up themselves; HQ set them up by hand.
- Sign-up feedback (21 Dec): each step opened halfway down, the left panel scrolled away, students typed their
  university, short ideas got through, the hub question was unclear, "Use my location" always failed, and the
  municipality list had no search.

## Part A Campuses and one ambassador a campus
- `campuses` table, seeded with all 26 public universities by campus (93 campuses) and all 50 public TVET colleges
  (head-office campus, with the number of campuses each college runs). HQ adds the remaining TVET campuses.
- **Staff › Campuses** (`/admin/campuses`): filter by province, kind and ambassador status; add one campus or many from
  a CSV (`institution, campus, town, province, kind`); hide a campus; free a campus (the ambassador steps down).
- Campus ambassador is a self-service role on the person path. The sign-up picker greys out campuses that already have
  an ambassador; the server claims the campus inside a locked transaction, so two people cannot take one campus.
- Ambassadors go through the Verified member check (ID, selfie, code of conduct, criminal record check), with a
  "Campus" step. HQ approval makes the campus theirs, creates its campus chapter, adds them as its ambassador and gives
  them a referral link. Rejection frees the campus.
- A chapter admin can no longer add a second ambassador to a chapter.

## Part B Sponsor / funder at sign-up
- "Sponsor / funder" on the organisation path asks the organisation's name and kind (government department, SETA,
  company, foundation, NGO, municipality). Underneath it is an organisation admin, remembered as `joined_as = sponsor`.
- It goes through the Verified member check (registration documents and criminal record check); HQ sees it as
  "Sponsor / funder". Approval creates the verified organisation, makes them its admin and opens the sponsor portal.

## Part C Sign-up fixes
- Each step opens at the top; the left panel stays in view while the form scrolls.
- Students choose their university or TVET campus by typing part of it (short names such as UJ or TUT work);
  "My college is not on the list" lets them type it. The profile keeps the campus.
- An idea needs at least 30 characters (up to 280); the counter says how many so far.
- "Are you part of an incubator, hub or programme?" is Yes or No. Yes lists the organisations HQ has checked, or
  "It is not on the list" with a box for its name. The university question is no longer mixed into it.
- "Use my location" was blocked by the site's own `Permissions-Policy` header; it now allows the site itself, and each
  failure says what to do (allow location in the browser, try again, or type the address).
- Municipality is a searchable list (name or district).
