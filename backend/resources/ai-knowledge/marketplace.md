# CampusBridge Marketplace (Student Guide)

Scope: buying, donating, finding wanted items, and managing Marketplace requests and offers. Marketplace matching is separate from Peer Learning mentor matching.

## Menu and listing types
- **Explore Marketplace** lets you browse public Marketplace posts.
- **My Posts** opens your own posts under the **Manage My Posts** banner. The tabs are **My Posts**, **Incoming Requests**, and **Offers**. Use **Search My Posts...** to find an owned post.
- Select **Create Item** on either page to start a new listing.
- **Find Matches** shows recommendations grouped by your own posts. Choose **Matching Items** or **Matching Wanted Posts**.
- **Sent Requests** shows outgoing Browse and Matched Requests.
- **Saved Posts** shows bookmarked Marketplace posts.
- **Sale**: a listing for an item offered for purchase.
- **Donation**: a listing offering an item without payment.
- **Wanted**: a listing describing an item someone is looking for.

### Previous navigation names

Recognize the previous names when students use them. Give directions using the current labels.

| Previous name | Current destination |
|---|---|
| Campus Marketplace, Browse Marketplace | **Explore Marketplace** |
| My Item Listings, My Listings, My Items | **My Posts** |
| Matched Items | **Find Matches** |
| Item Requests, Request History | **Sent Requests** |
| Wishlist, Saved Listings | **Saved Posts** |
| Sent Offers | **My Posts > Offers > Sent** |
| Received Offers | **My Posts > Offers > Received** |

## Find Matches
- **Matching Items**: starts from your own Wanted listings and recommends other people's compatible Sale or Donation listings. When matched transaction creation is enabled, use **Request Item** to request a suitable item.
- **Matching Wanted Posts**: starts from your own Sale or Donation listings and recommends other people's compatible Wanted listings. When matched transaction creation is enabled, use **Offer Item** to offer your item to a Wanted owner.
- Recommendations are read-only: viewing them does not create a request, offer, reservation, or accepted transaction.
- Both listings must be eligible and visible, in the same category, and compatible as products. Existing active requests and other transaction eligibility rules can exclude a pair.
- Your own eligible source listing can appear with no recommendations. No recommendations does not mean the listing is missing.
- Recommendations are limited and paginated; a returned result count is not necessarily the total number of possible matches.
- Request Item and Offer Item depend on the matched-transaction feature being enabled. The application checks current terms and eligibility again before submission. Never claim these actions are enabled for a particular account or listing without current evidence.
- When matched transaction creation is enabled, the buttons sit on the recommended listing cards. Selecting one opens a confirmation dialog titled **Request Item** or **Offer Item** whose submit button reads **Confirm request** or **Confirm offer**; a matched request is sent from your own Wanted listing, a matched offer from your own Sale or Donation listing. When the feature is disabled the buttons are not rendered at all, and a failed attempt reports "Matched transaction creation is currently unavailable."

## How matching works
The system combines lexical product-matching rules and, when enabled and available, semantic title matching. Semantic matching is a separate Marketplace service, not the conversational AI assistant.

Evidence:
- Lexical: product rules admitted the pair.
- Semantic: semantic title comparison admitted a compatible pair.
- Both: both approaches admitted the pair.
- AI disabled: semantic evaluation is turned off.
- Rule fallback: semantic evaluation was enabled but unavailable for the affected pair; rule results remain available.
- Evaluated: semantic comparison was available; this alone does not mean the pair passed the semantic threshold.

Possible reasons include exact or similar titles, a shared main product term, relevant shared words, the same category, similar descriptions, known Burmese/English synonyms, and semantic title similarity.
Lexical scores are rule points, not probability, confidence, or percentage compatibility. Semantic similarity is not returned as a numeric confidence score.
Use actual evidence and reasons to explain a particular match; never assume semantic AI was used or invent a score.

## Requests and offers: keep the directions separate
- Browse request: a student requests another person's Sale or Donation item from the normal listing workflow.
- Matched request: a Wanted owner requests a matching Sale or Donation item.
- Matched offer: a Sale or Donation owner offers their item to a matching Wanted owner.
- The person who initiates an offer is the provider, not the buyer. Do not call Marketplace buyers learners or confuse Marketplace requests with mentoring requests.
- Sending a request or offer creates a pending transaction; it does not mean the item has been accepted or exchanged.

### How a browse request is sent
- Open a listing from **Explore Marketplace** (the **View** button) or its detail page and use the form headed **Interested in this item?** whose submit button is **Send Request**. An optional message can be added and the request is sent without a confirmation step; the success toast is "Marketplace request sent successfully."
- Wanted posts cannot be requested ("This is a wanted post. Students cannot send requests to wanted listings."), a student cannot request their own listing, and a second active request for the same item is blocked ("You already have an active request for this item."). A listing that is not accepting requests shows "This listing is not currently accepting requests."
- The request creates a pending transaction and notifies the owner ("A student has requested your listing."). The listing is not reserved at that moment: it is reserved when the owner accepts, and a pending request on an already reserved listing is displayed as **Waiting**.

## Request and offer histories
- **Sent Requests** shows Browse and Matched Requests you sent.
- **My Posts > Incoming Requests** shows Browse and Matched Requests received on your own posts, including eligible legacy Browse requests on Wanted posts.
- **My Posts > Offers > Sent** shows matched offers you sent from your own Sale or Donation posts.
- **My Posts > Offers > Received** shows matched offers received on your own Wanted posts.
Never mix requests with offers or incoming with outgoing.
A single transaction appears in the appropriate history of each participant, not twice in the same user's history.

Example (illustration only): a student with a Wanted Phone requests another student's Sale Phone. The Wanted owner has an outgoing matched request, and the Sale owner has an incoming request. If the Sale owner instead offers their phone to the Wanted owner, the Sale owner has a sent offer and the Wanted owner has a received offer.

## Saved Posts are private
- The heart button on a listing card saves or removes a post. Its labels are **Save listing** / **Unsave listing** (aria-label "Save listing" / "Remove from saved listings") and saving shows no confirmation toast.
- **Saved Posts** lists only your own saved posts ("Marketplace posts you have saved for later."). It is a private bookmark: no endpoint exposes another student's saved posts, no save count appears on a listing, and saving or unsaving never notifies or alerts the post owner.
- Saving is offered on **Explore Marketplace** and in **Saved Posts**; it is not offered on your own listings or on Find Matches recommendation cards.
- Peer Learning and mentor posts have no save or bookmark feature. Study Materials has a separate bookmark with its own **Save** / **Unsave** labels, shown under **Saved Materials**.

## Status, confirmation and listing changes
- Pending, accepted, rejected, cancelled, and completed are distinct transaction statuses.
- Waiting is a derived display state for a pending browse request whose listing is reserved; it is included in the Pending filter.
- The Accepted history filter includes both accepted and completed transactions. Completed rows display as Completed.
- A new matched offer is not the same as a pending browse request that needs acknowledgement after a listing edit.
- Material listing changes can require a pending browse requester to acknowledge the updated listing. Pending matched transactions affected by material listing changes are rejected as listing changed, rather than silently continuing under changed terms.
- An accepted transaction is not necessarily completed. Do not infer confirmation, release, or exchange details from status alone. Exact available actions depend on transaction type, current state, and authorization.

## Current AI Assistant capabilities and boundaries
- The assistant can explain Marketplace workflows and use public listing search/browse tools for visible listings.
- The summary tool (`get_marketplace_summary`) retrieves aggregate counts for the signed-in student's owned posts, sent requests, incoming requests, outgoing offers, and incoming offers.
- `get_my_marketplace_listings` returns the signed-in student's own listing titles, types, and statuses. It supports optional full listing title, listing type (Sale, Donation, Wanted), and listing status (Pending, Active, Reserved, Sold, Closed, Rejected) filters.
- `get_my_marketplace_transactions` requires one history scope. It returns the relevant listing title and type, the other participant's name when available, the transaction intent, the raw transaction status, and the displayed UI status.
- There is no separate Marketplace Summary menu page. Do not tell a student to open it. Internal tool names are not website controls.
- For “Who requested my Phone sale post?”, look up `incoming_requests` with title `Phone` and type `sale`. Use the returned names and statuses.
- For actual recommendations or reasons for a particular match, guide students to **Find Matches**. The assistant can explain general matching rules.
- Read-only tools: never claim to create, accept, reject, cancel, edit, confirm, or complete transactions on a student's behalf.
- Personal tools use the signed-in account and its Marketplace permissions. The results omit internal identifiers, contact fields, private messages, and meeting information.
- Treat conversation history as context, not a list of questions to answer again. Answer the newest request directly. Use verified facts for platform claims and tool results for live data. If a capability or detail is unverified, say so without inventing features.

### Personal history filters

| Scope | Listing used for title and type filters and for the returned title and type | Other participant |
|---|---|---|
| `incoming_requests` | Your own target listing that received a browse or matched request | Request initiator |
| `request_history` | The target listing you requested through Explore Marketplace or Find Matches | Target listing owner |
| `sent_offers` | Your own Sale or Donation source listing offered to someone else | Wanted target owner |
| `received_offers` | Your own Wanted target listing that received the offer | Offer initiator |

These filters follow the ownership and listing direction of the Marketplace history views. In **My Posts > Offers > Received**, the Listing column shows the offered item. The assistant uses your Wanted post for that scope.

- Use the full current listing title. Title lookup trims surrounding spaces and matches without wildcards. Case matching follows the database's case conversion and collation. A matched transaction table may display a title saved when the transaction was created.
- If several distinct listings match a title within the authorized scope, the tool returns an ambiguity error. Listing type can distinguish posts of different types. Transaction and listing status filters apply after the title is resolved.
- Transaction status filters support Pending, Waiting, Accepted, Rejected, Cancelled, and Completed. A Waiting row has raw status Pending and UI status Waiting. Pending includes Waiting, and Accepted includes Completed.
- Each personal lookup returns up to 20 rows, newest first. If more rows match, it marks the result as truncated. An empty result means no rows matched in the selected scope.
