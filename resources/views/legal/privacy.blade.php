@php
    $app = config('app.name');
    $legal = config('legal');
    $email = $legal['email'];
    $ga = (bool) config('services.gtm.id');   // Google Analytics on our own pages, with consent
    $ads = $ga && config('services.gtm.advertising');   // and the Meta Pixel, with the same consent
@endphp

<x-layouts.public :full-title="'Privacy policy – '.$app" description="How {{ $app }} collects, uses and protects personal information when you book or run a business on it.">
    <article class="legal-doc mx-auto max-w-3xl px-4 py-16">
        <h1>Privacy policy</h1>
        <p class="legal-updated">Last updated {{ $legal['updated'] }}</p>

        <p>
            This policy explains what personal information {{ $app }} collects, why, who it's shared with and the choices you have.
            It covers our website, the booking websites we host for businesses, and our apps and emails.
        </p>

        <h2>1. Who we are</h2>
        <p>
            {{ $app }} is run by {{ $legal['name'] }}{{ $legal['address'] ? ', '.$legal['address'] : '' }}, based in Northern Ireland ("we", "us").
            @if ($email) You can contact us about privacy at <a href="mailto:{{ $email }}">{{ $email }}</a>. @endif
        </p>
        <p>We have two roles, depending on whose information it is:</p>
        <ul>
            <li>
                <strong>We're the controller</strong> for {{ $app }} accounts, the platform itself, payments for business subscriptions, and the visitor
                statistics described below. We decide how that information is used.
            </li>
            <li>
                <strong>Businesses are the controller of their own client records.</strong> When you book with a salon, barber or other business,
                that business decides how your booking details are used, and we look after them on its behalf. For questions about those records,
                contact the business; we'll help it answer you.
            </li>
        </ul>

        <h2>2. What we collect</h2>
        <h3>When you book an appointment</h3>
        <ul>
            <li>Your name, email address and mobile number.</li>
            <li>The appointment: business, service, any extras, team member, date and time, price, and any notes you add.</li>
            <li>Any photos you choose to add when booking, if the business asks for them. Only that business can see them.</li>
            <li>Your history with that business: past and upcoming bookings, cancellations and missed appointments.</li>
            <li>
                If you pay a deposit: payment is handled by Stripe. We never see or store your card number. We receive the payment's status and amount
                so the booking can be confirmed or refunded.
            </li>
            <li>
                If you save a card to book (some businesses ask for this instead of a deposit): the card is stored by Stripe in the business's own
                Stripe account, not by us. We only keep the card type and last four digits, so you and the business can see which card it is, and a
                record of any fee the business charges to it.
            </li>
        </ul>

        <h3>When you send a business an enquiry</h3>
        <ul>
            <li>
                If you use the enquiry form on a business's website: your name, email address, and any phone number, date and message you give. We pass
                it straight to that business by email, so it can reply to you, and don't keep a copy beyond a short note in the business's dashboard.
            </li>
        </ul>

        <h3>When you buy or are given a gift voucher</h3>
        <ul>
            <li>
                The buyer's name and email address, and if it's a gift, the name and email address of the person it's for and any message. We use them
                to email the voucher and receipt, and the business sees them so it can honour the voucher.
            </li>
            <li>
                The voucher's code, value, expiry date and what's been spent from it. Payment is handled by Stripe for the business; we never see or
                store card numbers.
            </li>
        </ul>

        <h3>When you create an account</h3>
        <ul>
            <li>Your name, email address, password (stored scrambled, never in readable form) and, if you give it, your mobile number.</li>
            <li>Bookings made while logged in, or with the same email address and then opened from your confirmation link, are linked to your account.</li>
        </ul>

        <h3>If you run a business on {{ $app }}</h3>
        <ul>
            <li>Business details: name, address, phone, email, opening hours, services and prices, photos, logo, website content and social media links.</li>
            <li>Team members: names, job titles, photos, bios, social media links, working hours and time off, and login details for team members with accounts.</li>
            <li>
                If you connect an Instagram Business or Creator account: its username and Instagram account ID, and an access token that lets us read
                your profile and posts. Instagram's login also always asks for permission to manage messages; we never read or send messages, post or
                comment. We use it only to show the reels you choose on your website. Disconnect it
                in the website builder and we delete the token straight away; removing {{ $app }} in Instagram's or Facebook's settings stops it working at once.
            </li>
            <li>
                Payments: subscriptions are billed by Stripe. If you take deposits, Stripe collects the details it needs to verify you and pay you
                (for example identity and bank details) directly; we receive your Stripe account's status, not your bank details.
            </li>
        </ul>

        <h3>When you visit a booking website</h3>
        <p>
            We count visits so businesses can see how their website is doing: how many people visited, where they came from (for example Instagram
            or Google), whether they used a phone or computer, their country, and whether they started or made a booking.
        </p>
        <p>
            We do this <strong>without cookies</strong> and without storing anything on your device. We don't keep your IP address. Instead, your
            IP address and browser are combined with a random value that is replaced every day and then deleted, to make a code that can't be turned
            back into your details. You count once a day, but we can't recognise you from one day to the next or identify you.
            Visits by search engines and by the business's own team aren't counted.
        </p>

        @if ($ga)
            <h3>When you use our own website</h3>
            <p>
                If you accept analytics cookies, we use Google Analytics to understand how people use the {{ $app }} website itself (our home page,
                "Explore", pricing, sign up and log in): pages visited, how you found us, the device and browser you used, your approximate
                location (town or country) and how long you stayed. We see this as statistics, not as information about you. If you don't accept,
                Google Analytics doesn't run at all. It's never used on businesses' booking websites or in the business dashboard.
            </p>
            @if ($ads)
                <p>
                    If you accept, we also use the Meta Pixel on those same pages, so Meta (Facebook and Instagram) can tell us how well our adverts
                    work and show them to people likely to be interested. Meta receives the pages you visit, your IP address and browser, and an
                    identifier stored in a cookie, and may link this to your Facebook or Instagram account if you have one. It never runs on
                    businesses' booking websites or in the business dashboard, and we don't send Meta your bookings or contact details.
                </p>
            @endif
        @endif

        <h3>If you report a business</h3>
        <p>
            What you tell us, and your name and email address if you give them, so we can look into it and contact you if we need more details.
            We don't share your details with the business you report.
        </p>

        <h3>Technical information</h3>
        <p>
            Like any website, our servers and our security provider (Cloudflare) process technical details such as your IP address, browser and the
            pages requested, to deliver the site and protect it from attacks and abuse. These logs are kept only for a limited time.
        </p>

        <h2>3. Why we use it, and our legal basis</h2>
        <ul>
            <li><strong>To provide the service you asked for</strong> (contract): making and managing bookings, accounts, deposits, and business subscriptions.</li>
            <li>
                <strong>To send service emails</strong> (contract and legitimate interests): booking confirmations, reminders before your appointment,
                cancellations, new-booking alerts to businesses, and billing notices. We keep a record of which emails were sent, so we can help if one
                goes missing. We don't send marketing emails to people who book.
            </li>
            <li>
                <strong>To text you a reminder</strong> (legitimate interests): if the business uses text reminders, we text your mobile number the
                day before your appointment. You can untick this when you book. We keep a record of the texts sent. We never send marketing texts.
            </li>
            <li>
                <strong>To keep businesses up to date</strong> (legitimate interests): business owners may get occasional news about {{ $app }}, such as
                new features or changes, and a reminder if their set-up isn't finished. Every such email has an unsubscribe link.
            </li>
            <li>
                <strong>To keep {{ $app }} secure and working</strong> (legitimate interests): preventing fraud and abuse, fixing problems, and limiting
                repeated booking attempts.
            </li>
            <li><strong>To give businesses visitor statistics</strong> (legitimate interests), counted in the privacy-friendly way described above.</li>
            @if ($ga)
                <li><strong>To understand and improve our own website</strong> with Google Analytics (consent, which you can withdraw at any time).</li>
            @endif
            @if ($ads)
                <li><strong>To measure and improve our own adverts</strong> with the Meta Pixel (consent, which you can withdraw at any time).</li>
            @endif
            <li><strong>To meet legal duties</strong> (legal obligation): for example keeping financial records for tax.</li>
        </ul>
        <p>We don't sell your information, {{ $ads ? 'use your bookings or contact details for advertising' : 'use it for advertising' }}, or make decisions about you by automated means that have legal or similar effects.</p>

        <h2>4. Who we share it with</h2>
        <ul>
            <li><strong>The business you book with</strong>, which sees your booking details and history with it.</li>
            <li><strong>Stripe</strong>, for deposits, payments to businesses and subscription billing.</li>
            <li><strong>Our hosting provider and Cloudflare</strong>, which run and protect our servers.</li>
            <li><strong>Our email delivery provider</strong>, to send booking and account emails.</li>
            <li><strong>Twilio</strong>, to send appointment reminder texts, if the business uses them. It receives your mobile number and the reminder.</li>
            @if ($ga)
                <li><strong>Google</strong>, which provides Google Analytics and Google Tag Manager on our own website, only if you accept {{ $ads ? 'cookies' : 'analytics cookies' }}.</li>
            @endif
            @if ($ads)
                <li><strong>Meta Platforms Ireland</strong>, which provides the Meta Pixel on our own website, only if you accept cookies. Meta is a joint controller with us for collecting this information and is responsible for what it does with it afterwards, under its own privacy policy (facebook.com/privacy/policy).</li>
            @endif
            <li>
                <strong>Services that booking websites load</strong>, which receive your IP address when you view a page that uses them:
                OpenStreetMap, for maps; Bunny Fonts, for some website fonts; and YouTube (in its privacy-enhanced mode) or Vimeo, if the business has
                added a video. Instagram and TikTok videos only load when you press play on them, and Instagram or TikTok may then set their own cookies.
                A business that connects its Instagram account can show its own reels in our player instead; those videos and their cover
                images are loaded from Instagram's servers, without cookies.
                Google Maps is only opened if you choose "Get directions".
            </li>
            <li><strong>Advisers and authorities</strong>, such as our accountant or the police, where the law requires it or to protect people's rights and safety.</li>
            <li><strong>A buyer</strong>, if {{ $app }} or its business is ever sold, who would have to keep to this policy.</li>
        </ul>
        <p>
            Some of these providers handle information outside the UK, for example in the European Union or the United States. Where they do, we rely
            on the protections UK law requires, such as UK adequacy regulations, the UK–US data bridge or the UK's approved contract terms.
        </p>

        <h2 id="cookies">5. Cookies</h2>
        <p>{{ $app }} uses cookies that are needed for it to work. These don't need your consent:</p>
        <ul>
            <li>a session cookie, which keeps you logged in and remembers your place while booking;</li>
            <li>a security cookie, which protects forms from being submitted by other websites.</li>
        </ul>
        <p>
            We also store your light or dark display choice{{ $ga ? ', and your cookie choice,' : '' }} in your browser. Stripe's payment pages are run by
            Stripe and use their own cookies to prevent fraud.
        </p>
        @if ($ga)
            <h3>{{ $ads ? 'Analytics and advertising cookies' : 'Analytics cookies' }} (only if you accept)</h3>
            <p>
                On our own website, and on businesses' booking websites, we ask before using Google Analytics, which sets the cookies <code>_ga</code> and <code>_ga_…</code> to tell visits
                apart. They last up to two years. Nothing from Google loads until you choose "Accept", and choosing "Reject" is just as easy.
                {{ $ads ? 'Google Analytics' : 'Advertising features are switched off. Google' }} may process this information in the United States, under the UK–US data bridge.
            </p>
            @if ($ads)
                <p>
                    With the same choice we use the Meta Pixel, which sets the cookies <code>_fbp</code> (three months) and, when you arrive from a
                    Facebook or Instagram advert, <code>_fbc</code> (three months). Meta may process this information in the United States, under the
                    UK–US data bridge.
                </p>
            @endif
            <p>
                Your choice is remembered for 12 months. You can change it at any time with "Cookie settings" at the bottom of our pages; if you
                withdraw consent, we delete the {{ $ads ? 'Google Analytics and Meta' : 'Google Analytics' }} cookies. Each booking website asks
                separately, and has its own "Cookie settings" link. The analytics on booking websites are ours, used to improve {{ $app }}; the business
                doesn't receive them.
            </p>
        @else
            <p>We use no analytics, advertising or tracking cookies.</p>
        @endif

        <h2>6. How long we keep it</h2>
        <ul>
            <li><strong>Accounts:</strong> until you delete your account (you can do this in your account settings) or ask us to.</li>
            <li>
                <strong>Booking records:</strong> for as long as the business keeps using {{ $app }}, so it can see its history. When a business
                leaves, we delete or anonymise its client records within a reasonable time, unless the law requires us to keep them.
            </li>
            <li><strong>Photos you add to a booking:</strong> {{ \App\Support\BookingPhotos::KEEP_DAYS }} days after the appointment.</li>
            <li><strong>Payment and billing records:</strong> for six years, as UK tax law requires.</li>
            <li><strong>Individual website visits:</strong> 90 days. After that only daily totals are kept, which don't relate to anyone.</li>
            <li><strong>Records of emails sent:</strong> 90 days.</li>
            <li><strong>Records of texts sent:</strong> the number and message for 90 days. After that only the count is kept.</li>
            <li><strong>Reports about businesses:</strong> as long as needed to deal with them and keep a record of what we did.</li>
            @if ($ga)
                <li><strong>Google Analytics:</strong> 14 months, after which Google deletes it.</li>
            @endif
            @if ($ads)
                <li><strong>Meta Pixel:</strong> Meta keeps this under its own policy; the cookies on your device last three months.</li>
            @endif
        </ul>

        <h2>7. Your rights</h2>
        <p>You can ask to:</p>
        <ul>
            <li>get a copy of the information we hold about you;</li>
            <li>have it corrected if it's wrong, or deleted;</li>
            <li>restrict or object to how we use it, including where we rely on legitimate interests;</li>
            <li>receive it in a portable format, for information you gave us.</li>
        </ul>
        <p>
            @if ($email) Email <a href="mailto:{{ $email }}">{{ $email }}</a>. @else Contact us. @endif
            We'll reply within one month. For a business's client records, we'll pass your request to that business and help it respond.
        </p>
        <p>
            If you have an account, you can also download a copy of your information yourself, at any time, from your account settings
            ("Download my data"), and delete your account there.
        </p>
        <p>
            If you're unhappy with how we've handled your information, you can complain to the UK's Information Commissioner's Office
            (<a href="https://ico.org.uk" target="_blank" rel="noopener">ico.org.uk</a>). If you live in the Republic of Ireland you can also contact the
            Data Protection Commission (<a href="https://www.dataprotection.ie" target="_blank" rel="noopener">dataprotection.ie</a>).
            We'd appreciate the chance to put things right first.
        </p>

        <h2>8. Keeping it safe</h2>
        <p>
            Everything is sent over encrypted connections, passwords are stored scrambled, you can turn on two-factor login (a code from your phone as well as your password), access within a business is limited to its own team, and
            card payments are handled entirely by Stripe. Our own staff only open someone's account to help with a problem or keep the service safe,
            and every time they do is recorded. No system is perfectly secure, but if something went wrong that put your information at risk,
            we'd tell you and the regulator as the law requires.
        </p>

        <h2>9. Children</h2>
        <p>Accounts are for people aged 16 and over. A parent or guardian can book appointments for a child using their own details.</p>

        <h2>10. Changes to this policy</h2>
        <p>
            If we change this policy we'll update the date at the top, and for significant changes we'll tell account holders by email or on the site
            before they take effect. See also our <a href="{{ \App\Support\MainSite::route('terms') }}">terms and conditions</a>.
        </p>
    </article>
</x-layouts.public>
