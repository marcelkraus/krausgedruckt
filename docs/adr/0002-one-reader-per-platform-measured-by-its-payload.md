# One reader per platform, measured by its payload

The print-order assistant reads what a platform says about a model—title, summary, picture, license—through one reader per platform behind `ModelReader`. Today there is one: Printables' pages answer a server with a bot check, so `PrintablesReader` asks the platform's own GraphQL interface at `api.printables.com`, which needs no key.

A platform joins only once its payload is measured, not its status code. A page rendered in the browser can answer a server with 200 and carry Open Graph tags that are the same generic ones on every model; Thingiverse does. A reader that trusts them gives every model the platform's own name as its title, which is worse than no preview, because the card is what the visitor confirms.

A reader serves its whole platform: an address on it that is no model—a profile, a collection, a search—fails as `NotAModelPage`, so the visitor learns a mistake he can fix, not that we do not read his platform.
