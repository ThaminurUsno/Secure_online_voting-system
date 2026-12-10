"""
Seed corpus for the ban-appeal triage classifier.

These are hand-written, synthetic appeals. They exist so the model has something
sensible to start from on day one. Real accuracy comes from retraining on appeals
that moderators have actually reviewed (the admin AI page has a button for it).
"""

LABELS = {
    "mistaken_otp": "Mistaken OTP failures",
    "shared_network": "Shared device or network",
    "account_compromise": "Possible account compromise",
    "suspicious_intent": "Suspicious intent",
    "unclear": "Reason not clear",
}

SEED = {
    "mistaken_otp": [
        "I typed the verification code wrong a few times because the digits in the email were small.",
        "The OTP email arrived late and by then the code had expired, so I kept retrying and got locked out.",
        "I entered the wrong OTP several times by mistake. I am a real voter and I only wanted to verify my email.",
        "My OTP kept failing because I was copying an old code from a previous email.",
        "I did not realise each new code cancels the previous one, so my earlier codes were rejected.",
        "I made typing mistakes on the six digit code and the system banned my account.",
        "The code expired before I could type it because my internet was very slow.",
        "I pressed resend twice and then used the first code, which of course failed. That was my mistake.",
        "I was using my phone keypad and kept mistyping the one time password.",
        "I confused the zero and the letter O when entering the verification code.",
        "My email inbox was delayed so I used an expired OTP again and again.",
        "I tried the code many times because I thought the page was not responding. It was just my error.",
        "Several wrong code attempts happened because I was in a hurry and not reading carefully.",
        "The verification code never seemed to work for me, I probably typed it in wrongly more than once.",
        "I made repeated mistakes entering the OTP, nothing more than that. Please restore my account.",
        "I could not find the latest email so I tried an older OTP multiple times.",
    ],
    "shared_network": [
        "I registered from my university hostel wifi where hundreds of students share the same connection.",
        "My brother and I live in the same house and both created accounts from the same laptop.",
        "We use one router at home and my whole family registered from it on the same evening.",
        "I was at an internet cafe when I registered and many other people were using the same network.",
        "My office network gives everyone the same public address so the system probably saw many accounts from one place.",
        "I share a computer with my parents and we each registered our own account on it.",
        "Our mess has one shared wifi and several of my friends signed up at the same time.",
        "I used a mobile data hotspot that other people were also connected to.",
        "My wife and I registered on the same device because we only have one phone with internet.",
        "The campus network is shared by everyone, that is why many registrations came from the same address.",
        "We are four roommates on the same broadband line and all of us signed up within an hour.",
        "I registered from a community centre computer that many villagers use.",
        "My family has a single smartphone so each of us logged in from that one device.",
        "My neighbours and I use the same shared internet connection in our building.",
        "I was on a public library computer and others were registering from there as well.",
        "Everyone in our hostel floor registered together using the shared connection.",
    ],
    "account_compromise": [
        "I received an OTP I never requested and I think someone else is trying to use my account.",
        "My password was leaked and I believe a stranger logged in as me.",
        "I did not do any of those failed attempts. Somebody else must have accessed my account.",
        "My phone was stolen and the person may have used my email to log in.",
        "I got a phishing message asking for my password and I think I may have entered it on a fake site.",
        "Someone hacked my email account and requested verification codes on my behalf.",
        "I saw a login from a place I have never been to, it was not me.",
        "I think my account was taken over because I never tried to sign in at that time.",
        "A stranger called pretending to be from the election commission and asked for my code.",
        "I shared my OTP with a caller who claimed to help me and now my account is banned.",
        "My email was compromised last week and I suspect that is why this happened.",
        "I did not create those sessions, my account seems to be hijacked by someone else.",
        "I lost my laptop and my browser was still logged in. Someone else could have used it.",
        "Unknown people have my login details. I changed nothing and I never made those attempts.",
        "There was suspicious activity on my account that I did not do, I believe I was hacked.",
        "My friend got into my account without my permission and tried the codes.",
    ],
    "suspicious_intent": [
        "I created a few extra accounts to see how many I could make before the system noticed.",
        "I registered several relatives so they do not have to come and I did the voting for them.",
        "I was only testing whether the system could be fooled with different emails.",
        "Unban me now or I will tell the newspapers about this unfair system.",
        "I made multiple accounts because I wanted my candidate to get more votes.",
        "A party worker paid me to register people and I did it with many email addresses.",
        "I wanted to see if I could bypass the one vote rule using another account.",
        "I used a script to register accounts quickly. I did not think it would matter.",
        "I registered for my friends who are abroad and was going to vote on their behalf.",
        "I tried different national ID numbers to see if the form would accept fake ones.",
        "It is not a big deal, I only used somebody else's details to check the form.",
        "I know the rules but I wanted to try more than one account anyway.",
        "Just unban me, I will find another way to vote if you do not, nobody can stop me.",
        "I borrowed a neighbour's national ID because he does not care about voting.",
        "I tried to automate the sign up form because I wanted to see how fast it could go.",
        "My group of supporters asked me to make accounts in bulk for the election.",
    ],
    "unclear": [
        "Please unban me.",
        "I did nothing wrong, unban my account.",
        "Why was I banned. Fix it.",
        "Help, my account is blocked.",
        "I want to vote, please let me in.",
        "Unban request.",
        "Please check my account again and remove the ban as soon as possible.",
        "I am a genuine voter, kindly restore access.",
        "My account is banned and I do not know why.",
        "Remove the ban please, thank you.",
        "There must be some mistake with my account.",
        "Kindly review my case and unban me.",
        "I need access to my account, this is unfair.",
        "Please look into this matter.",
        "I do not understand what happened, can you help me.",
        "Banned without any reason, please help.",
    ],
}

OPENERS = [
    "", "", "", "Hello. ", "Dear moderator, ", "Respected sir, ", "Hi, ", "To whom it may concern, ",
    "I am writing about my ban. ", "Please read this carefully. ",
]
CLOSERS = [
    "", "", "", " Please review my account.", " Thank you for your time.", " I hope you can help.",
    " I respectfully request an unban.", " Kindly restore my access.",
]
URGENT_CLOSERS = [
    " I need access today because the voting closes soon.",
    " This is urgent, the election ends in a few hours.",
    " Please act quickly, today is the last day for me to vote.",
]
