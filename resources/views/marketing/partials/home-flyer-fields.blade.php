{{-- One thing at a time: a press on a word of their page opens it here, beside the word, and what is
     typed is on the page as it is typed (homepage/flyer.js). It is never a form to fill in: AI has
     written the page from the flyer before any of this is seen. --}}
<div class="hm-ed" data-hm-ed hidden role="dialog" aria-label="Change this">
    <div data-hm-pane="name"><label><span>Your page</span><input type="text" data-hm-name maxlength="60" autocomplete="off" placeholder="Your studio, club or band"></label></div>
    <div data-hm-pane="about"><label><span>What you put on</span><input type="text" data-hm-f="about" maxlength="120" autocomplete="off" placeholder="In a few words"></label></div>
    <div data-hm-pane="title"><label><span>Event</span><input type="text" data-hm-f="title" maxlength="120" autocomplete="off" placeholder="What is it called?"></label></div>
    <div data-hm-pane="date"><label><span>Day</span><input type="text" data-hm-f="date" autocomplete="off" placeholder="Pick a day"></label></div>
    <div data-hm-pane="time">
        <label><span>Starts</span><input type="time" data-hm-f="start"></label>
        <label><span>Ends</span><input type="time" data-hm-f="end"></label>
    </div>
    <div data-hm-pane="place">
        <label><span>Place</span><input type="text" data-hm-f="venue" maxlength="120" autocomplete="off" placeholder="Where is it?"></label>
        <label><span>Address</span><input type="text" data-hm-f="address" maxlength="160" autocomplete="off" placeholder="Street and city"></label>
    </div>
    <div data-hm-pane="price">
        <label><span>Price</span><input type="text" data-hm-f="price" maxlength="80" autocomplete="off" placeholder="Free or $10"></label>
        <label><span>Ticket link</span><input type="text" inputmode="url" data-hm-f="link" maxlength="200" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Sell them here, or paste a link"></label>
    </div>
    <button type="button" class="hm-btn" data-hm-ed-done>Done</button>
    <x-honeypot />
</div>
