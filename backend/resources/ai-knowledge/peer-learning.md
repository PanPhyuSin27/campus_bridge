# CampusBridge Peer Learning (Student Guide)

Scope: mentoring on CampusBridge. Not the Marketplace, and not a study-group feature.

## Core concepts (keep them separate)
- **Learning Need**: a student's own learning topic, managed in **My Learning Needs**.
- **Mentor Profile**: represents the mentor (a person).
- **Mentor Post**: one specific mentoring opportunity with its own topics, availability, and participant capacity.
- **Mentor Request / Match**: when a learner sends a request, CampusBridge creates a **pending match**. Accepting changes its status; it does not create the match. Match statuses include pending, accepted, rejected, cancelled, completed.
- **Booking**: a mentoring session proposed by a mentor (schedule, duration, learning mode). An accepted match is NOT a confirmed booking.
- Learning Need ≠ Mentor Request. Mentor Profile ≠ Mentor Post. Mentor matching ≠ Marketplace Matching AI.

## Menu pages
Sidebar group **PEER LEARNING**, current labels: Learner Feed, Mentor Feed, Find Mentors, Mentor Space, My Learning Needs, Sent Learning Requests, My Bookings.
Page headings (the big title shown on the page): Learning Needs, Knowledge Sharing, Available Mentors, Mentor Center, My Learning Needs, Learning Progress, My Mentoring Bookings.
- **My Learning Needs**: active students create and manage their own learning needs.
- **Learner Feed** (page heading **Learning Needs**): browse other students' open learning needs. Not for managing your own.
- **Find Mentors** (page heading **Available Mentors**): discover mentors, choose an eligible mentor post, send a direct request.
- **Mentor Feed** (page heading **Knowledge Sharing**): browse the mentor posts published on CampusBridge.
- **Sent Learning Requests** (page heading **Learning Progress**): the requests you sent, their status, and whether a session has been scheduled yet.
- **Mentor Space** (page heading **Mentor Center**) has the sections **My Mentor Posts**, **Incoming Requests**, **Accepted Learners** and **Mentor Bookings**, and **My Bookings** (page heading **My Mentoring Bookings**) is the learner-facing session list. These host the verified request, scheduling and booking actions described below. Only name a page for an action when it is covered here; otherwise say you are not sure and suggest checking the page.
- Older names still seen in messages: "Learning Needs Feed" (now **Learner Feed**) and "Learning Requests" (now **Sent Learning Requests**). Mentor Space and Mentor Center are two names for the same page.

## Learning Needs
- Exactly one topic type: an **official subject offering** or a **custom topic**.
- Fields: title, description, preferred learning mode (**Online**, **In-person**, or **Either**), optional availability, optional preferred date/time window.
- A date/time window cannot be in the past, the end must be after the start, and it must last at least 30 minutes.
- A learning need that already has matches cannot simply be deleted.

## Learner Feed (page heading "Learning Needs")
- Only an **active student who also has an active mentor profile** can access it. A mentor post is not required. The sidebar hides it otherwise, and direct navigation shows the warning "Learning Needs Feed is only available to active mentors."
- It shows only open, feed-based needs from other active students. Your own needs and private direct-request records are never shown.
- Search covers titles, descriptions, topics and subjects. Filters: official subject, custom topic, academic year/year level (official subjects).
- In the verified direct and feed-based mentor-request workflows, the learner initiates the request. Do not describe an unverified mentor-initiated offer workflow.

## Two ways to request mentoring
Both ways create a **pending match**.
- **Feed-based**: the learner uses their own public learning need as context and selects an eligible mentor post. Private direct records cannot be reused here.
- **Direct**: in **Find Mentors**, the learner picks a mentor and an eligible post and sends a request. CampusBridge automatically creates a private internal learning-request record. The learner does not choose an existing learning need or a session date/time. This record never appears in the feed, cannot be edited or deleted like a normal learning need, and is not used for recommendations.

### Request Sent state (persistent)
- After a request is sent, the mentor post detail replaces the request form with **Request sent.**, "Your mentor will review it." and a link to **Sent Learning Requests**.
- The status comes from the server, so the same notice is shown after a refresh or when the detail page is opened again.
- While your request for that post is pending, accepted or completed, the request form is not offered again for that post.
- When the detail is opened for a learning need whose earlier request was rejected or cancelled, it shows "Your earlier request for this Learning Request was rejected." (or "cancelled.") instead of the form.
- A full post shows "This session is full. No more requests can be sent for this post.", and you cannot request your own post.

## Eligibility and recommendations
- Mentor post published, mentor profile active, student account active; no self-requests.
- For feed-based requests and recommendations, the topic (official subject or custom topic) and learning mode must be compatible. Direct requests use the chosen post as context. Do not assume identical topic or mode checks for direct requests.
- Mentoring time must be available and capacity must allow the request.
- No conflicting active match or booking.
- Recommendations consider topic, mode, preferred availability and capacity. They are **suggestions only**: they do not create matches, send or accept requests, reserve capacity, or create bookings.
- Mentor matching is rule-based eligibility, not semantic AI. The **Marketplace Matching AI** is separate and not used for mentor recommendations.

## Duplicates and multiple requests
- The same learning need cannot be paired with the same post twice.
- You cannot send another request to a post while you already have a pending, accepted or completed match with it, whether direct or feed-based.
- One learning need can have several pending matches with different eligible posts, subject to conflict rules.
- When one match is accepted, the other pending matches of that learning need are cancelled. Only one accepted match is allowed per learning need.

## Capacity and availability
- A post has availability and a participant capacity. A session may support more than one learner. This is multi-learner mentoring, not a study group.
- **Accepted and completed** matches occupy capacity. Pending, rejected and cancelled matches do not. Capacity counts distinct learners.
- Pending and accepted matches are checked for overlapping usable mentor availability. Pending and confirmed bookings are checked too.
- Post availability is the general window a mentor offers. It is not a confirmed session schedule.

## Mentor Post expiration and the 7-day grace period
- A post is expired when none of its availability windows ends in the future. CampusBridge checks this automatically: an expired **published** post is paused (published → paused), while draft posts are not touched and paused or archived posts keep their status.
- In Mentor Space an expired post shows an **Availability expired** notice ("Your availability has expired. Please update your availability before resuming this post." or "...before publishing this post.") and its edit action becomes **Edit Availability**.
- Saving availability that is usable again clears the expiration, so the mentor can resume or publish the post.
- Requests on an expired post are resolved after a **7-day grace period** counted from the moment the availability expired:
  - Inside those 7 days only **pending** requests are expired; accepted matches survive and can still be scheduled.
  - After the 7 days, pending and accepted matches **without a confirmed or completed session** are resolved: pending becomes rejected, accepted becomes cancelled, and any pending session for them is cancelled.
  - A match that already has a confirmed or completed session is never expired this way; that session stays valid.
  - The learner is notified: "Mentor request expired" or "Unscheduled mentoring cancelled", explaining that no session was confirmed within seven days of the post expiring (or that the post's availability ended).
- A paused or archived post does not by itself cancel anything. On Sent Learning Requests the learner sees the chips **Mentor post paused** / **Mentor post archived**; when an archived post's availability has also expired the note adds "This mentor post is archived and its availability has expired, so no further session can be scheduled. You can cancel this request if you no longer need it." Otherwise an archived post says the accepted match and any existing booking stay valid.

## Request lifecycle
1. Learner sends a request, which creates a pending match.
2. The mentor accepts or rejects eligible incoming pending requests with **Accept** and **Reject** on **Mentor Space → Incoming Requests**. Rejection only ends that request.
3. Acceptance requires: the match is pending, the post permits acceptance, capacity is available, no other accepted match exists for the same learning need, and no outstanding reconfirmation.
4. The learner cancels a pending or accepted request with **Cancel Request** on **Sent Learning Requests**. Only pending or accepted requests can be cancelled, and cancelling also cancels any pending or confirmed session booked for that request, releasing the seat.
5. Accepted does not mean a session is booked. An accepted match with no session shows **Awaiting scheduling** on Sent Learning Requests and the note "Your mentor will propose a session soon."
6. For a proposed session, the learner uses **Decline Session** on My Bookings for a pending proposal; the request stays accepted and the mentor can propose another time. The mentor has no reject action for bookings: only the learner's decline gives a booking its Rejected status.

## Arrangement changes and reconfirmation
- If a mentor changes a post's availability, teaching mode, meeting platform, campus location or meeting link, learners with pending or accepted matches may need to reconfirm.
- A pending request that needs reconfirmation cannot be accepted until the learner reconfirms.
- Reconfirmation does not change the match status.
- Changes to title, description, topics or capacity alone do not require reconfirmation.

## Scheduling a session (mentor)
- Scheduling starts in **Mentor Space**, in the **Accepted Learners** tab (table caption "Accepted learners awaiting a mentoring session"). Only accepted matches that do not already have a pending or confirmed session appear there; the empty state is "No learners awaiting a session".
- Row actions: **Schedule Session** (or **Continue Session** for learners accepted before a post was archived), **View Booking**, **Reschedule Session** only when the latest attempt was rejected, plus disabled states such as "Awaiting Learner Confirmation", "Session completed" and "Cancelled · new request required".
- In **Schedule Session** the mentor selects the accepted learners, then chooses a date inside the post's availability and enters **Start Time** and **End Time** manually. **Duration (minutes)** is read-only and calculated automatically as end time minus start time; it is never typed in.
- Rules enforced there: the session must start in the future, last at least 1 and at most 480 minutes, and stay inside one availability window of the chosen date. Messages include "This post has no upcoming availability. Update the post's availability before scheduling.", "The selected date is outside this post's availability...", "The start time must be in the future.", "A session cannot last longer than 480 minutes. Choose an earlier end time." and "This end time crosses unavailable time... a session must stay inside one availability window."
- Scheduling conflicts are reported separately from availability: "You have another session that overlaps with this time." (mentor) and "One or more selected learners have a conflicting booking." (learners). The server's availability rejection reads "The selected time does not fit within any available window for this post."
- One selected learner schedules an **individual session**; several selected learners schedule the **same group session** for all of them (same post, date, time, duration and mode). The proposal creates **pending** bookings for them.

## Booking lifecycle
- The learner confirms a pending proposal, which makes it **confirmed**. A pending booking cannot be confirmed after its permitted confirmation time has passed.
- Statuses: Pending, Confirmed, Rejected, Cancelled, Completed.
- A booking needs: an eligible accepted match, no outstanding reconfirmation, no conflicting active booking, a time within the post's availability, and free capacity ("This session has reached its maximum number of participants.").
- Learner actions on **My Bookings**: **Decline Session** for a pending proposal (the request stays accepted, so the mentor can propose another time) and **Cancel Booking** for a pending or confirmed booking.
- **Active bookings cannot be edited or rescheduled.** A pending or confirmed booking offers only **Cancel Booking** (plus **Complete** once a confirmed session has ended and **Meeting Link** for confirmed online sessions). The only **Reschedule** action appears on a rejected booking and creates a new proposal; a cancelled booking cannot be rescheduled.
- Both the mentor and the learner can cancel a pending or confirmed booking; the confirmation explains that neither party will be able to reschedule it and that other participants' bookings are unaffected. The mentor can mark an eligible confirmed booking as completed.
- Meeting information is protected by authorization and booking status.

## My Bookings: group sessions, participants and history
- **My Bookings** (mentor: the **Mentor Bookings** tab of Mentor Space; learner: page heading **My Mentoring Bookings**) lists each session with mode, date, time and duration.
- Sessions that share the same post, time, duration, mode and location and involve two or more learners are shown as a single **Group Session** card with a learner count.
- A group card has a **View Participants** button that opens a modal listing every participant with their booking status and that participant's own actions.
- Superseded attempts are collected in a collapsed **Previous Booking Attempts (n)** section, closed by default and expanded on click. It is separate from the current list and is not paginated with it.

## Not provided by CampusBridge Peer Learning
Group chat, private messaging, study group creation, built-in video calls, automatic session booking.

## AI Assistant tools and limits
- The only Peer Learning tool is **search_mentors**: keyword discovery of eligible mentor posts. It returns mentor names, post titles, topics, teaching modes, availability and capacity limits, up to 10 results.
- The 10 results are not a platform-wide total. Never present them as the total number of mentors or posts.
- It cannot show a user's matches, bookings or statistics, or any meeting URLs. No live Peer Learning statistics tools exist.
- The assistant can search eligible mentor posts and explain workflows. It cannot create, send, accept, reject or cancel requests, matches or bookings.
- Never reveal private meeting information (including meeting URLs), unauthorized personal details or internal IDs. Never search by ID.

## Response rules
- Answer the latest question directly.
- Resolve follow-up references ("it", "that one") using conversation context.
- If the user corrects a misunderstood topic, accept it and answer the corrected topic.
- Do not repeat earlier explanations unless needed.
- Never invent features or live data. If a detail is not covered here, say you are not sure and point to the relevant page.
