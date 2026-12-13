<?php
// Question library. era => category => list of questions.
// fact = something concrete and quick; story = a memory to tell; view = a belief, lesson or opinion.
// Age prompts ("Tell me a story from when you were 12") are generated in bin/setup.php.
return [
    'early_childhood' => [
        'fact' => [
            'What do you know about the day you arrived in the world? Who told you the story?',
            'Tell me about your parents. Where did they come from, and what were they like?',
            'What is your very earliest memory?',
            'Describe the first home you remember, room by room if you can.',
            'Who lived in your house when you were small?',
            'What was your favourite toy, and what happened to it?',
            'What did you call your grandparents?',
            'Did you have any pets when you were little? What were they like?',
        ],
        'story' => [
            'Tell me about a time you got lost or scared as a small child.',
            'What is a story your parents used to tell about you as a baby or toddler?',
            'Tell me about a typical bedtime in your house when you were little.',
            'Tell me about a holiday or celebration from your earliest years.',
            'What is a smell, sound or taste that takes you straight back to being little? Tell me why.',
            'Tell me about the first time you remember feeling really proud.',
        ],
        'view' => [
            'What do you think your parents were like as young parents?',
            'What do you think children today are missing that you had?',
            'Looking back, what do you think shaped you most before you started school?',
            'Was your early childhood a happy one? What makes you say so?',
        ],
    ],

    'childhood' => [
        'fact' => [
            'What was your first school like, and how did you get there each day?',
            'Who was your best friend in elementary school?',
            'What did your parents do for work while you were growing up?',
            'What did a typical Saturday look like when you were around 10?',
            'What were your chores at home?',
            'What foods do you remember most from your childhood kitchen?',
            'What games did you play outside with the neighbourhood kids?',
            'What did you want to be when you grew up?',
            'What were your brothers and sisters like? Or what was it like being an only child?',
            'How did your family celebrate birthdays?',
        ],
        'story' => [
            'Tell me about a teacher who made a big impression on you.',
            'Tell me about a time you got in trouble as a kid.',
            'Tell me about a family trip or outing you still remember.',
            'Tell me a story about one of your grandparents.',
            'Tell me about the best present you ever got as a child.',
            'Tell me about a time you were sick or hurt as a kid. Who looked after you?',
            'Tell me about your favourite holiday growing up and how your family spent it.',
            'Tell me about a time you did something brave as a kid.',
        ],
        'view' => [
            'What is something your mother taught you that you still believe?',
            'What is something your father taught you that you still believe?',
            'Were you raised with any faith or beliefs? How did that shape you?',
            'What rules in your house did you think were unfair at the time? Do you still think so?',
            'What did your family value most?',
        ],
    ],

    'teens' => [
        'fact' => [
            'What high school did you go to, and what was it like?',
            'What music were you listening to as a teenager, and where did you hear it?',
            'What was your first job, and what did it pay?',
            'Did you have a curfew? How late was it?',
            'What did you and your friends do on a Friday night?',
            'What did you wear that you would be embarrassed by now, or still love?',
            'Which subjects did you love, and which did you dread?',
            'Did you learn to drive as a teen? Who taught you?',
        ],
        'story' => [
            'Tell me about your first crush.',
            'Tell me about your first date.',
            'Tell me about a time you broke the rules as a teenager.',
            'Tell me about your closest friend in high school and what you got up to.',
            'Tell me about a school dance, game or event you remember.',
            'Tell me about a summer from your teen years that stands out.',
            'Tell me about a time you felt like you didn\'t fit in.',
        ],
        'view' => [
            'What did you think your life would look like when you grew up?',
            'What advice would you give your 16-year-old self?',
            'How was being a teenager then different from being a teenager now?',
            'Who did you look up to as a teenager, and why?',
        ],
    ],

    'young_adult' => [
        'fact' => [
            'When did you leave home for the first time, and where did you go?',
            'What was your first place of your own like?',
            'Tell me about your first car. What did it mean to you?',
            'What did things cost back then? Rent, groceries, a movie ticket.',
            'Did you go to college, university or a trade school? What did you study?',
            'Which jobs did you have in your twenties?',
            'Where did you travel when you were young?',
            'Which news events from your twenties do you remember most clearly?',
        ],
        'story' => [
            'Tell me about the biggest risk you took in your twenties.',
            'Tell me how you met your spouse or partner.',
            'Tell me about your wedding day, or another big day from your twenties.',
            'Tell me about a road trip or adventure from your twenties.',
            'Tell me about a time money was tight in your twenties and how you got by.',
            'Tell me about the moment you felt you had truly become an adult.',
            'Tell me about a friend from your twenties who mattered a lot to you.',
        ],
        'view' => [
            'What was the hardest lesson you learned as a young adult?',
            'What advice would you give your 25-year-old self?',
            'What did you believe in your twenties that you have since changed your mind about?',
            'What do you think makes a relationship last?',
        ],
    ],

    'building' => [
        'fact' => [
            'Where were you living and working in your thirties?',
            'If you have children, what was each of them like as a baby?',
            'What did a normal weekday look like for you in your thirties?',
            'What car did you drive in your thirties and forties?',
            'Who were your closest friends during these years?',
            'What did your family do for holidays and vacations in these years?',
        ],
        'story' => [
            'If you are a parent, tell me about the day your first child was born.',
            'Tell me about a time you had to start over.',
            'Tell me about a proud moment at work.',
            'Tell me about a family tradition you started yourself.',
            'Tell me about the hardest year of your thirties or forties.',
            'Tell me a funny story about your kids, or about kids you were close to.',
            'Tell me about a house you lived in that felt like home.',
        ],
        'view' => [
            'How did you balance work and home life?',
            'If you are a parent, what did you hope your children would learn from you?',
            'Is there anything you would do differently as a parent or partner?',
            'What did success mean to you in your thirties?',
        ],
    ],

    'middle' => [
        'fact' => [
            'Where were you living in your fifties?',
            'What hobbies or interests did you pick up in your middle years?',
            'What was the best trip you took in these years?',
            'What jobs or roles did you have in your forties, fifties and sixties?',
            'When did you become a grandparent, if you have?',
        ],
        'story' => [
            'Tell me about the first time you held a grandchild, if you have one.',
            'Tell me about a big change you made in your middle years.',
            'Tell me about an accomplishment you are proud of outside of family.',
            'Tell me about a loss from these years and how you carried it.',
            'Tell me about a friendship that grew stronger later in life.',
            'Tell me about the day you retired, or slowed down.',
        ],
        'view' => [
            'What do you know at 60 that you wish you had known at 40?',
            'How has your idea of what matters changed as you got older?',
            'What has being a grandparent, or an older relative, taught you?',
            'Was there a career or dream you didn\'t get to pursue? How do you feel about that now?',
        ],
    ],

    'later' => [
        'fact' => [
            'What does a typical day look like for you now?',
            'Who do you talk to most these days?',
            'What are you reading, watching or listening to lately?',
            'Where do you live now, and how long have you been there?',
        ],
        'story' => [
            'Tell me about a moment in the last few years that made you really happy.',
            'Tell me about something new you learned or tried later in life.',
            'Tell me about a recent conversation that stayed with you.',
            'Tell me about a family gathering in recent years that you loved.',
        ],
        'view' => [
            'What does a perfect day look like for you now?',
            'What are you still curious about?',
            'What is the best part of getting older? And the hardest?',
            'What do you want your grandchildren to know about you?',
        ],
    ],

    'whole_life' => [
        'fact' => [
            'Which places have you lived over your life? List as many as you can.',
            'What jobs have you had over your life?',
            'Which family heirlooms, recipes or traditions came down to you?',
            'Which book, film or song has stayed with you the longest?',
            'Is there a story behind your name?',
            'Which inventions or changes surprised you most in your lifetime?',
        ],
        'story' => [
            'Tell me a family story that gets told over and over.',
            'Tell me about the best trip you have ever taken.',
            'Tell me about a time you were really scared.',
            'Tell me about someone who changed the course of your life.',
            'Tell me about a time you laughed until you cried.',
            'Tell me about the hardest thing you have ever been through.',
            'Tell me about a place that has felt most like home.',
        ],
        'view' => [
            'What do you believe in most deeply?',
            'What is the best advice anyone ever gave you?',
            'What are you most grateful for?',
            'What do you wish you had known sooner?',
            'How would you like to be remembered?',
            'If your life story were a book, what would you call it?',
            'What makes you laugh the hardest?',
            'What has been the most important decision of your life?',
        ],
    ],
];
