@php
    $app = config('app.name');
    $legal = config('legal');
    $email = $legal['email'];
    $trial = config('billing.trial_days');
    $grace = config('billing.grace_days');
    $included = config('billing.included_barbers');
@endphp

<x-layouts.public :full-title="'Terms and conditions – '.$app" description="The terms for booking appointments and running a business on {{ $app }}.">
    <article class="legal-doc mx-auto max-w-3xl px-4 py-16">
        <h1>Terms and conditions</h1>
        <p class="legal-updated">Last updated {{ $legal['updated'] }}</p>

        <p>
            These terms apply when you use {{ $app }}: to book appointments ("clients"), or to take bookings and run a booking website for your
            business ("businesses"). By creating an account or making a booking you agree to them. Please also read our
            <a href="{{ \App\Support\MainSite::route('privacy') }}">privacy policy</a>.
        </p>
        <p>
            {{ $app }} is run by {{ $legal['name'] }}{{ $legal['address'] ? ', '.$legal['address'] : '' }}, Northern Ireland ("we", "us").
            @if ($email) Contact us at <a href="mailto:{{ $email }}">{{ $email }}</a>. @endif
        </p>

        <h2>1. What {{ $app }} does</h2>
        <p>
            {{ $app }} is a booking platform. Businesses list their services and availability, and clients book with them. When you book, your
            agreement for the service itself (the haircut, treatment and so on) is <strong>between you and the business</strong>. We provide the
            booking system; we don't provide the services and aren't responsible for how they're carried out, their price or their quality.
            Any complaint about a service should go to the business first.
        </p>

        <h2>2. Accounts</h2>
        <ul>
            <li>You must be 16 or over to create an account, and the details you give must be accurate.</li>
            <li>Keep your password safe. You're responsible for what happens under your account, and should tell us if you think someone else has used it.</li>
            <li>You can delete your account at any time in your account settings.</li>
        </ul>

        <h2>3. Booking as a client</h2>
        <ul>
            <li>
                <strong>Your booking</strong> is confirmed when you see the confirmation page and receive a confirmation email. Some businesses ask you
                to log in before booking.
            </li>
            <li>
                <strong>Prices</strong> are set by the business. A price shown as "from" may go up depending on what you have done, which the business
                will explain. You pay the balance to the business, usually at your appointment.
            </li>
            <li>
                <strong>Cancelling:</strong> each business sets how long before an appointment you can cancel free of charge; this is shown when you
                book and in your confirmation. You can cancel online, from your confirmation email or "My bookings", up to that point. After that,
                contact the business directly.
            </li>
            <li>
                <strong>Deposits:</strong> some businesses ask for a deposit to secure a booking. It's paid to the business (through Stripe) and
                taken off your bill. It's refunded automatically if you cancel within the free cancellation period or the business cancels.
                If you cancel later or don't turn up, the business may keep it.
            </li>
            <li>
                <strong>Saved cards:</strong> some businesses ask you to save a card instead. Nothing is taken when you book. If you don't turn up,
                cancel inside the business's cancellation period or arrive late, the business may charge the fee it shows you before you book,
                and you'll be emailed a receipt. Questions about a fee are for the business that charged it.
            </li>
            <li>
                <strong>Missed appointments:</strong> businesses can record when a client doesn't turn up. Please cancel if you can't make it, so
                someone else can have the time.
            </li>
            <li>
                <strong>Your legal rights</strong> as a consumer, for example under the Consumer Rights Act 2015, aren't affected by these terms or by
                any business's policies.
            </li>
        </ul>

        <h2>4. Using {{ $app }} as a business</h2>
        <h3>Subscription</h3>
        <ul>
            <li>
                New businesses get a free trial of {{ $trial }} days. A card is needed to start, and you won't be charged if you cancel before the
                trial ends.
            </li>
            <li>
                After the trial, the subscription is billed monthly in advance by Stripe at the prices shown on our pricing page when you subscribe:
                a monthly plan that includes {{ $included }} bookable {{ Str::plural('team member', $included) }}, plus a monthly charge for each
                extra bookable team member. When your team changes, the charge is adjusted automatically, and Stripe works out any part-month
                difference.
            </li>
            <li>
                <strong>Price changes:</strong> we'll email you before a change to your prices applies to you. For a price increase we'll give at least
                30 days' notice, so you can cancel first if you don't want to continue.
            </li>
            <li>
                <strong>Failed payments:</strong> if a payment fails, you have {{ $grace }} days to update your card. After that your booking website
                and dashboard are paused until the subscription is paid; your information is kept.
            </li>
            <li>
                <strong>Cancelling:</strong> you can cancel at any time from Billing. You keep access until the end of the period you've paid for.
                We don't refund part-months.
            </li>
            <li>Prices are shown without VAT unless we say otherwise; if VAT applies, it's added at the applicable rate.</li>
        </ul>

        <h3>Taking deposits</h3>
        <p>
            To take deposits, you connect a Stripe account and agree to Stripe's own terms, including the
            <a href="https://stripe.com/connect-account/legal" target="_blank" rel="noopener">Stripe Connected Account Agreement</a>. Deposits are
            paid to your Stripe account. Stripe charges its own processing fees. We may also charge a platform fee on online payments; we'll tell you
            before one applies to you. Refunds made because a client cancelled in time, or because you cancelled, are taken from your Stripe balance.
        </p>
        <p>
            If you ask clients to save a card, you may only charge the fees you set out before they booked, and only when what happened matches the fee
            (for example, a no-show fee only when the client didn't turn up). You're responsible for those charges, including any refunds and disputes.
        </p>

        <h3>Your responsibilities</h3>
        <ul>
            <li>Keep your business details, services, prices, opening hours and availability accurate, and honour the bookings you accept.</li>
            <li>Set out your own cancellation and deposit rules clearly, and deal with your clients fairly and lawfully.</li>
            <li>
                Only upload content (photos, text, logos, videos) that you own or have permission to use, and that doesn't break the law or anyone's
                rights. You also confirm you have permission to show the photos and details of the team members you add.
            </li>
            <li>Make sure everyone you give access to your dashboard keeps to these terms. You're responsible for what they do.</li>
            <li>Only use clients' details to provide and manage their bookings with you, and keep to data protection law.</li>
        </ul>

        <h3>Your content and website</h3>
        <p>
            You keep ownership of everything you upload. You give us permission to host, copy and show it for as long as you use {{ $app }}, so we can
            run your booking website, your listing on our "Explore" pages, and booking emails. We may remove content that breaks these terms or
            the law. Your website address is provided as part of the service and can't be transferred.
        </p>

        <h3>Your clients' information (data processing)</h3>
        <p>
            You're the controller of your clients' information, and we process it on your behalf as your processor. In line with UK data protection law,
            we will:
        </p>
        <ul>
            <li>only use it to provide {{ $app }} to you and as you instruct through the service, unless the law requires otherwise;</li>
            <li>make sure the people who can access it are bound by confidentiality;</li>
            <li>keep it secure with appropriate technical and organisational measures;</li>
            <li>
                only use the providers listed in our <a href="{{ \App\Support\MainSite::route('privacy') }}">privacy policy</a> to help us, under
                written terms giving the same protection, and tell you about changes to them;
            </li>
            <li>help you respond to clients exercising their rights, and with security and data protection duties;</li>
            <li>tell you without undue delay if we become aware of a breach affecting your clients' information;</li>
            <li>delete or return it when you leave {{ $app }}, unless the law requires us to keep it;</li>
            <li>give you the information needed to show we keep to these duties.</li>
        </ul>

        <h2>5. Using {{ $app }} fairly</h2>
        <p>Nobody may:</p>
        <ul>
            <li>make fake bookings, list fake businesses or pretend to be someone else;</li>
            <li>use {{ $app }} to send spam, or for anything unlawful, harmful, misleading or offensive;</li>
            <li>try to get into accounts or data that aren't theirs, or interfere with how {{ $app }} works;</li>
            <li>copy or scrape {{ $app }} in bulk, or use it to build a competing service.</li>
        </ul>

        <h2>6. Availability and changes</h2>
        <p>
            We work hard to keep {{ $app }} running, but it may sometimes be unavailable, for example for maintenance or because of problems with
            providers we rely on. We keep improving {{ $app }} and may change or remove features. If a change significantly reduces what a paying
            business gets, we'll tell you in advance.
        </p>

        <h2>7. Suspending or closing accounts</h2>
        <p>
            We may suspend or close an account, or remove a business's listing or website, if these terms are seriously or repeatedly broken, if
            payment isn't made, or if we have to by law. Where it's reasonable we'll warn you first and give you the chance to put things right.
        </p>

        <h2>8. Our responsibility to you</h2>
        <ul>
            <li>
                Nothing in these terms limits our liability for death or personal injury caused by our negligence, for fraud, or for anything else
                the law doesn't allow us to limit, and nothing affects your statutory rights as a consumer.
            </li>
            <li>
                We aren't responsible for services provided by businesses, or for losses caused by events outside our reasonable control.
            </li>
            <li>
                For businesses: we aren't liable for loss of profit, revenue, business or goodwill, or for indirect losses. Our total liability to a
                business in any 12 months is limited to the subscription fees it paid us in that period.
            </li>
        </ul>

        <h2>9. Changes to these terms</h2>
        <p>
            We may update these terms, for example when we add features or the law changes. We'll update the date at the top, and tell account holders
            about significant changes before they take effect. If you keep using {{ $app }} after that, the new terms apply; if you don't agree, you
            can close your account.
        </p>

        <h2>10. Law and disputes</h2>
        <p>
            These terms are governed by the law of Northern Ireland, and disputes go to the courts of Northern Ireland. If you're a consumer living
            elsewhere in the UK or in the Republic of Ireland, you keep the protection of your local law and can bring a claim in your local courts.
            @if ($email) If something's wrong, please email <a href="mailto:{{ $email }}">{{ $email }}</a> first and we'll try to sort it out. @endif
        </p>
    </article>
</x-layouts.public>
