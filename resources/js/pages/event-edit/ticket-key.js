// A new ticket type's key, which the form's data (the types a page opens with) and the ticket types'
// component (a type added on the page) both give out (docs/REFACTOR_PLAN.md, F1 stage B).

// A ticket type that is not saved yet has no id, so a promo code limited to it names it by a key
// of this page's (posted as tickets[i][key]; SyncTicketSetup gives the code the new id). The
// page's own stamp keeps a new type's key apart from one a refused save gave back.
const ticketKeyStamp = Date.now().toString(36);
export function newTicketKey(uid) {
  return 'new-' + ticketKeyStamp + '-' + uid;
}
