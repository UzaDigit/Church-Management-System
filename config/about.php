<?php

/**
 * What a member tells KDTC about themselves, so that it can serve them better. The screens, the checks and the Excel file all read this list.
 * need = asked when registering; many = more than one answer; place = chosen after the region (PlaceFields.vue, public/places); apart = asked on its own as the last step of registering, after the meaning of salvation (SalvationQuestion.vue), and answered only by the member. Keys are stored, so do not change one that is in use.
 */
return [
    'gender' => ['sw' => 'Jinsia', 'en' => 'Gender', 'need' => true, 'options' => ['female' => ['Mwanamke', 'Female'], 'male' => ['Mwanaume', 'Male']]],
    'age_group' => ['sw' => 'Umri', 'en' => 'Age group', 'need' => true, 'options' => ['u18' => ['Chini ya miaka 18', 'Under 18'], '18-24' => ['18–24', '18–24'], '25-34' => ['25–34', '25–34'], '35-44' => ['35–44', '35–44'], '45-54' => ['45–54', '45–54'], '55-64' => ['55–64', '55–64'], '65+' => ['65 na zaidi', '65 and over']]],
    'marital' => ['sw' => 'Hali ya ndoa', 'en' => 'Marital status', 'need' => true, 'options' => ['single' => ['Sijaoa / Sijaolewa', 'Single'], 'engaged' => ['Mchumba', 'Engaged'], 'married' => ['Nimeoa / Nimeolewa', 'Married'], 'separated' => ['Tumetengana', 'Separated'], 'divorced' => ['Nimeachika / Nimetalikiana', 'Divorced'], 'widowed' => ['Mjane / Mgane', 'Widowed'], 'private' => ['Sipendi kusema', 'I prefer not to say']]],
    'education' => ['sw' => 'Kiwango cha elimu', 'en' => 'Education level', 'need' => true, 'options' => ['none' => ['Sikusoma shule', 'No schooling'], 'primary' => ['Msingi', 'Primary'], 'secondary' => ['Sekondari (O-Level)', 'Secondary (O-Level)'], 'advanced' => ['Sekondari (A-Level)', 'Secondary (A-Level)'], 'certificate' => ['Astashahada / Ufundi', 'Certificate / Vocational'], 'diploma' => ['Stashahada', 'Diploma'], 'degree' => ['Shahada', 'Degree'], 'postgraduate' => ['Uzamili au zaidi', 'Postgraduate']]],
    'work' => ['sw' => 'Aina ya kazi', 'en' => 'Type of work', 'need' => true, 'options' => ['government' => ['Mwajiriwa serikalini', 'Government employee'], 'private_sector' => ['Mwajiriwa sekta binafsi', 'Private sector employee'], 'business' => ['Biashara / Nimejiajiri', 'Business / Self-employed'], 'farming' => ['Kilimo, ufugaji au uvuvi', 'Farming, livestock or fishing'], 'casual' => ['Vibarua', 'Casual work'], 'ministry' => ['Huduma ya kanisa', 'Church ministry'], 'home' => ['Kazi za nyumbani', 'Homemaker'], 'student' => ['Mwanafunzi', 'Student'], 'none' => ['Natafuta kazi', 'Looking for work'], 'retired' => ['Mstaafu', 'Retired']]],

    'profession' => ['sw' => 'Taaluma au ujuzi', 'en' => 'Profession or skills', 'need' => true, 'max' => 160],
    'children' => ['sw' => 'Idadi ya watoto', 'en' => 'Number of children', 'need' => true, 'number' => 30],
    'district' => ['sw' => 'Wilaya', 'en' => 'District', 'place' => true, 'max' => 120],
    'ward' => ['sw' => 'Kata', 'en' => 'Ward', 'place' => true, 'max' => 120],
    'street' => ['sw' => 'Mtaa au kijiji', 'en' => 'Street or village', 'place' => true, 'max' => 120],
    'saved' => ['sw' => 'Ameokoka?', 'en' => 'Saved?', 'apart' => true, 'options' => ['yes' => ['Ndiyo', 'Yes'], 'no' => ['Bado', 'Not yet']]],
    'saved_when' => ['sw' => 'Aliokoka lini', 'en' => 'Saved when', 'apart' => true, 'max' => 7],
    'saved_ready' => ['sw' => 'Yuko tayari kuokoka?', 'en' => 'Ready to be saved?', 'apart' => true, 'options' => ['yes' => ['Yuko tayari sasa', 'Ready now'], 'talk' => ['Anataka kuzungumza na mtu kwanza', 'Wants to talk to someone first'], 'not_yet' => ['Bado', 'Not yet']]],
    'baptised' => ['sw' => 'Umebatizwa?', 'en' => 'Have you been baptised?', 'need' => true, 'options' => ['yes' => ['Ndiyo', 'Yes'], 'no' => ['Bado', 'Not yet']]],
    'church_role' => ['sw' => 'Huduma yako kanisani', 'en' => 'Your service in church', 'need' => true, 'max' => 120],
    'needs' => ['sw' => 'KDTC ikusaidie nini?', 'en' => 'How can KDTC help you?', 'need' => true, 'many' => true, 'options' => ['purpose' => ['Kujua kusudi langu', 'Finding my purpose'], 'word' => ['Kukua katika Neno', 'Growing in the Word'], 'prayer' => ['Maisha ya maombi', 'A life of prayer'], 'marriage' => ['Ndoa na uchumba', 'Marriage and courtship'], 'parenting' => ['Malezi ya watoto', 'Raising children'], 'money' => ['Usimamizi wa fedha', 'Managing money'], 'business' => ['Kazi na biashara', 'Work and business'], 'counsel' => ['Ushauri wa kichungaji', 'Pastoral counsel'], 'serve' => ['Nafasi ya kutumika', 'A place to serve']]],
    'free' => ['sw' => 'Muda unaopatikana', 'en' => 'When you are available', 'need' => true, 'many' => true, 'options' => ['weekday' => ['Siku za kazi mchana', 'Weekdays'], 'evening' => ['Jioni', 'Evenings'], 'saturday' => ['Jumamosi', 'Saturday'], 'sunday' => ['Jumapili', 'Sunday'], 'online' => ['Mtandaoni tu', 'Online only']]],
    'heard' => ['sw' => 'Uliisikiaje KDTC?', 'en' => 'How did you hear about KDTC?', 'need' => true, 'options' => ['friend' => ['Rafiki au ndugu', 'Friend or relative'], 'church' => ['Kanisani', 'At church'], 'event' => ['Kwenye tukio la KDTC', 'At a KDTC event'], 'social' => ['Mitandao ya kijamii', 'Social media'], 'website' => ['Tovuti', 'Website'], 'other' => ['Nyingine', 'Other']]],
    'contact_name' => ['sw' => 'Mtu wa karibu (jina)', 'en' => 'Next of kin (name)', 'need' => true, 'max' => 120],
    'contact_phone' => ['sw' => 'Simu ya mtu wa karibu', 'en' => 'Next of kin’s phone', 'need' => true, 'max' => 30, 'phone' => true],
];
