# Credit for Paymenter

A wallet for the customers of your shop. By Bloxent, part of Zrzur.

<!-- cover -->
![Credit for Paymenter: a wallet, gift cards and points](art/cover.png)
<!-- /cover -->

- **History.** Every change of credit with its reason, its invoice and the balance after it, whoever made it: a payment, Paymenter, an admin or another extension.
- **Bonus for topping up.** "Top up 20 and get 10% on top", by percent or a fixed amount, with a limit, with dates, for everybody or only the first time. The customer gets the one that is worth most.
- **Gift cards.** Make up to 1000 at once and get a file with the codes, or sell them as a product. For one person or for many, with an end or without.
- **Presents.** A customer pays a gift card for somebody else, writes a few words and picks the day. The person gets a letter and a page of their own, and the giver sees when it was opened. Cards that were bought already can be sent on too.
- **Codes that are no money:** more days for a service, a larger product (at the new price or the old one), or a product for some weeks. For one person or a whole event.
- **Paying together.** A page of your shop with a goal, a bar and the people who helped. If you allow it, customers make such a page for their own server: friends pay, and it becomes their credit, never money.
- **Points.** For real money only, and changed into credit by the customer. You set the rate for each currency.
- **Welcome credit** after a confirmed e-mail address, once.
- **A warning** when the credit will not pay the next days.
- Seven languages, and it looks like your theme. With Bloxent Roost it takes every design.

<!-- pictures -->
## In pictures

### A wallet for every customer

Credit, points, gift cards and everything that happened to them.

![The wallet of a customer](art/page.webp)

### A present for somebody

Your customer writes a few words and picks the day. The letter goes out by itself.

![The form for a present, with the presents given before](art/give.webp)

### Paying together

A goal, a bar, and the people who helped.

![A page where people pay together for new machines](art/pot.webp)

### Friends pay for the server

A customer shares the page of their own server. What comes in is their credit.

![The page of a customer with what friends paid](art/friends.webp)

### Gift cards

Sell them, or make many at once for an event.

![The list of gift cards](art/cards.webp)

### More for those who top up

A share or a fixed sum on top, from the amount you choose.

![The list of bonuses](art/bonus.webp)

### Where every cent went

Each change with its reason and the credit after it.

![The history of all wallets](art/history.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install credit` on the command line. By hand:
<!-- /way -->

1. Turn on credit in Paymenter: *Settings → Credits*.
2. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentCredit`.
3. Turn on **Credit** and set what you need. Everything beyond the history is off until you set it.
4. Codes, presents and pages to pay together stand under *Credit* in the admin area.

Tried with Paymenter 1.6.3.

## Good to know

- Whoever pays for a present or helps somebody needs an account, because there is an invoice. Receiving a present needs none until it is used.
- The code of a present never stands in the letter, only on its page. Words in letters and on pages cannot carry addresses of websites.
- When somebody gets back what they paid for a friend, it is taken from the credit of the friend, as far as it is still there.
- A code for a product works best with a product that asks nothing when it is ordered.
- Not tried: a real payment provider and a real mailbox.
- Codes are money. They lie encrypted in the database and are found by a fingerprint made with your `APP_KEY`. **If you change that key, codes nobody used yet stop working.**
- A person has 8 tries in 15 minutes, an address 30.
- When a payment is refunded, its points and its bonus go back, and gift cards bought with it that nobody used are turned off after a full refund. Credit that was spent already is not taken: the balance never goes below zero.
- Paymenter only tells extensions about refunds it knows of. A refund made at the payment service and not written into Paymenter changes nothing here.
- The history begins when you turn the extension on.
- Removing the extension deletes its tables, so also unused gift cards and points. The credit itself belongs to Paymenter and stays.
- Rules about donations and gift cards (how long they must work, tax) differ from country to country. Ask somebody who knows yours.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
