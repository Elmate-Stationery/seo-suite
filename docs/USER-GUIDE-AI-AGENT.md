# User guide: AI Agent

For people who use the AI Agent. Technical details: [setup](07-ai-agent-setup.md), [features](08-ai-agent-features.md), [Search Console and results](09-search-console-and-results.md), [competitors and content](10-competitors-and-content.md).

## What it does, in short

It looks for pages that need work, suggests better texts, and shows them to you. **You decide.** It does not publish pages, invent figures or promise rankings.

| It does by itself | It never does by itself |
|---|---|
| Find weak pages, read figures from Google, check links, read competitor pages, make reports | Publish or replace page text, add links, redirect, hide or delete pages |
| Fill empty SEO fields, **only** if an administrator chose automatic mode | Change SEO text that a person wrote |

## Set it up once (administrator)

1. Get an API key from an AI service (Claude, ChatGPT, Gemini or another). It costs money per use; set a limit there. A normal chat subscription is not enough.
2. **SEO Suite › AI Agent › Settings › Connection**: choose the service, paste the key, **Save and test connection**.
3. **Automation**: leave "Review first". Check the requests per day (20) and the budgets per day, month and task, then **Save changes**. Background work starts only after a budget was saved.
4. **Brand and language**: say in one or two true sentences what your business does, for whom, and which words to avoid.
5. Optional, but very useful: [connect Search Console](09-search-console-and-results.md#91-connecting-google-search-console).

With a budget, the price of your model must be known. If you see a message about it, enter the price under *Model prices*.

## Your first suggestion (10 minutes)

1. Open a page you know well and find the AI panel in the SEO box.
2. Ask for suggestions. You get three titles and descriptions.
3. Choose, press **Use selected**, change what you like.
4. Press **Update**. Only now it is saved.

Try five pages before you start anything bigger.

## Working through many pages

1. **Dashboard › Find pages that need SEO work.** Look at the estimated cost.
2. **Process queue now.**
3. **Review queue**: left is what is there now, right is the suggestion.

| Button | Use it when |
|---|---|
| Apply selected | The text is true and better |
| Edit, then apply | Almost right |
| Reject | Wrong. Say why in a few words: it helps the next time |
| Revert applied changes | You changed your mind |
| Try again | It failed or is out of date |

**Check each time:** Is every statement true? Are numbers, prices and names right? Does it sound like us? Would a visitor find what is promised?

## A page is "protected" or "waiting". Why?

Strong pages are protected, because a change can only hurt. After a change, a page waits some weeks so you can see whether it helped. You can go on anyway with a reason; better wait.

Is a page important to you? An administrator can press **Protect this page** in the AI panel of the editor and write why. **Remove protection** undoes it.

## The screens

| Screen | Open it when you want to… |
|---|---|
| Dashboard | see what is going on |
| Review queue | approve suggestions |
| Content | find empty or short pages and plan texts |
| Links | connect pages, repair broken links |
| Assistant | ask about your site, write down rules |
| Insights & tools | find pages with chances or losses |
| Keyword research | collect ideas, compare with a competitor page |
| Competitors | follow what others change |
| Results & indexing | see whether changes helped and what Google has indexed |
| Activity log | see what was asked and what it used |
| Settings | change how it works |

You may see only Review queue, Content and Links. That depends on your role.

## How do I…

**…write a new page?** Content › **Plan a new page** › fill in the brief. Put true facts in; the AI may only use these. › **Save and start a draft** › read and correct › **Approve: create a WordPress draft** › open the draft in WordPress and publish it yourself. Or tick **Publish at a set time**, choose the date and press **Approve and schedule**: WordPress publishes it then.

**…fill an empty page?** Content › Empty › **Write a text**. Same steps; ends with **Approve and write to the page**.

**…add links?** Links › suggestions › read the sentence › approve. It can be undone.

**…find out why clicks fell?** Insights & tools › Content decay. Read the cause before you change anything: if fewer people search, a new title does not help.

**…follow a competitor?** Competitors › add the domain. The first look takes a while; after that changes appear. Phrases there are only words they use, not rankings.

**…know whether Google has my page?** Results & indexing › Indexing. "Opened Search Console" or "sent to IndexNow" does not mean indexed.

**…ask something?** Assistant › Ask, for example "Which pages lost clicks last month, and why?"

**…teach it our style?** Assistant › Strategy notes, for example "Rule: we say 'customers', not 'clients'." Only true facts.

**…see if ChatGPT & co. mention us?** Assistant › AI search. One answer is one sample.

## What the words mean

| Word | Meaning |
|---|---|
| Impressions | How often your page was shown in Google |
| Position | Average place in the results |
| No data | There is no reliable figure. Nothing is guessed |
| Insufficient data | Too few visits to judge |
| Improved / Declined | Compared with similar pages you did not change |
| Out of date | The page changed after the suggestion was made |
| Held back | Protected or waiting |
| Observed phrase | Words seen on a page, not search volume |
| Index | Google's store. Only pages in it can be found |

## Image texts

With *AI image texts* switched on, open an image in the Media Library and press **Suggest texts** in the box *AI image texts*. You get a title, alt text, caption and description. Edit them, then accept or reject each one, or all at once. Nothing is saved without you. More: [Image texts](08-ai-agent-features.md#811-image-texts-media-library).

## What does it cost?

Each page is usually one request, sometimes two or three. These need **no** AI: content list, links, competitors (reading), Search Console, indexing, alerts and reports. The Dashboard shows use and limits. At 80% of a limit, background work stops so that people can go on.

The most a request may cost is checked **before** it is sent; what does not fit is not sent. One AI task runs at a time. In a hurry: switch the AI Agent **off** (AI Agent › Settings, at the top). More: [Cost control](07-ai-agent-setup.md#76-cost-control).

## A simple routine

| When | Do |
|---|---|
| Weekly, 20 minutes | Alerts, Review queue, one or two link suggestions |
| Monthly, 1 hour | Monthly report, Results, Content: next steps of the top pages, notes |
| Every three months | Check brand texts, competitors, budget; remove old notes |

## If something does not work

| What you see | What to do |
|---|---|
| "Connect an AI provider first" | Ask the administrator for a key |
| Limit or budget reached | Wait, or ask to raise it |
| "Another AI task is running" | Wait until it is finished |
| The AI Agent is switched off | An administrator switches it on under AI Agent › Settings |
| "The answer got lost…" | It is not repeated by itself; queue the page again if you want |
| Queue paused | Read the notice, then **Resume now** |
| No suggestion for a page | It is hidden, protected, resting or nearly empty; the reason is shown |
| A suggestion is nonsense | Reject with a reason; improve *About the business* |
| A wrong fact | Reject; correct your page or your notes |

More: **Help for this screen** at the top of each screen, and [Troubleshooting](13-troubleshooting.md).

## Five rules

1. Read before you approve.
2. Put in true facts; never invented ones.
3. Change few pages at once, then wait.
4. Do not touch what works.
5. Figures come from Google or a named source, or there are none.
