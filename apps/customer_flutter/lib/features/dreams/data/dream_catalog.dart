import 'dream_dictionary.dart';

// Editorial references stay in comments, outside the customer-facing data.
const dreamCatalog = [
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงู',
    englishTitle: 'Snake',
    terms: ['งู', 'อสรพิษ'],
    meaning:
        'งูมักแทนคนที่จะเข้ามาใกล้ชิด ถ้างูเพียงเลื้อยผ่าน ลองนึกถึงคนที่เพิ่งรู้จักหรือความรู้สึกที่ยังไม่ได้บอกกัน',
    englishMeaning:
        'A snake can point to a new connection or feelings that have yet to be shared.',
    numbers: ['56', '65', '59'],
    // https://toolsiam.com/dream/snake
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันเห็นน้ำ',
    englishTitle: 'Water',
    terms: ['น้ำ', 'แม่น้ำ', 'สายน้ำ'],
    meaning:
        'ตำราให้ดูว่าน้ำในฝันเป็นอย่างไร น้ำที่มองเห็นก้นบ่อสื่อถึงความราบรื่น ส่วนน้ำขุ่นชวนให้นึกถึงเรื่องที่ยังไม่กระจ่าง',
    englishMeaning:
        'Clear water suggests an easy passage. Murky water may reflect a situation that still feels uncertain.',
    numbers: ['17', '22', '217'],
    // https://dream.thdata.co/water/
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันถึงบ้านเก่า',
    englishTitle: 'Old home',
    terms: [
      'บ้านเก่า',
      'บ้านหลังเก่า',
      'บ้านสมัยเด็ก',
      'บ้านที่เคยอยู่',
      'บ้านเดิม',
      'บ้านเกิด',
      'บ้านเก่าที่เคยอยู่',
      'old house',
      'childhood home',
    ],
    meaning:
        'การกลับไปบ้านหลังเดิมอาจสะท้อนความคิดถึงช่วงที่รู้สึกอบอุ่น ถ้าบ้านยังอยู่ในสภาพดี บางคนมองว่าเป็นจังหวะกลับไปสานต่อเรื่องที่เคยพักไว้',
    englishMeaning:
        'An old home can evoke a sense of belonging. A well-kept house can suggest returning to a project you once set aside.',
    numbers: ['14', '46', '489'],
    // https://www.sanook.com/horoscope/335738/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่างูรัด',
    englishTitle: 'Snake coiling around you',
    terms: [
      'งูรัด',
      'งูพัน',
      'งูเลื้อยมาพัน',
      'งูมารัด',
      'งูพันตัว',
      'งูรัดตัว',
      'งูมาพัน',
      'งูตัวใหญ่รัด',
      'งูใหญ่มารัด',
      'snake wrapping',
    ],
    meaning:
        'ความเชื่อเรื่องงูรัดมักผูกกับรักที่มาอย่างไม่ทันตั้งตัว ถ้าในฝันรู้สึกอึดอัด ก็อาจนึกถึงความสัมพันธ์ที่ใกล้กันจนอยากมีพื้นที่ส่วนตัว',
    englishMeaning:
        'A sudden embrace may suggest unexpected romance, or a bond that leaves little personal space.',
    numbers: ['56', '65', '59'],
    // https://toolsiam.com/dream/snake
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูใหญ่',
    englishTitle: 'Large snake',
    terms: [
      'งูใหญ่',
      'งูตัวใหญ่',
      'งูยักษ์',
      'งูเผือก',
      'big snake',
      'white snake',
    ],
    meaning:
        'งูขนาดใหญ่หรือสีขาวเป็นภาพแทนแรงสนับสนุน อาจมีคนที่มีประสบการณ์ชวนให้ลองงานที่ใหญ่ขึ้น',
    englishMeaning:
        'A large or white snake can symbolize a mentor opening the door to a bigger opportunity.',
    numbers: ['56', '65', '59'],
    // https://toolsiam.com/dream/snake
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่าถูกงูกัด',
    englishTitle: 'Snake bite',
    terms: [
      'งูกัด',
      'โดนงูกัด',
      'ถูกงูกัด',
      'งูมากัด',
      'งูกัดมือ',
      'งูกัดขา',
      'งูฉก',
      'งูตัวใหญ่กัด',
      'งูตัวใหญ่มากัด',
      'snake bit',
      'bitten by a snake',
    ],
    meaning:
        'บางตำรามองรอยกัดเป็นคำเตือนเรื่องความไว้ใจ ขณะที่อีกแนวมองว่าอาจมีเรื่องใหม่เข้ามาทั้งด้านงานและความรัก',
    englishMeaning:
        'A bite may point to a question of trust. Other readings connect it with changes at work or in love.',
    numbers: ['65', '09', '562'],
    // https://dream.thdata.co/snake-bite/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่างูไล่กัด',
    englishTitle: 'Chased by a biting snake',
    terms: ['งูไล่กัด', 'งูวิ่งไล่กัด', 'งูไล่ตามมากัด'],
    meaning:
        'งูที่ตามมาไล่กัดสื่อถึงเรื่องขัดใจกับคนที่เจอกันบ่อย เช่น เพื่อนบ้าน ลองทบทวนว่ามีเรื่องไหนที่ยังเข้าใจกันคลาดเคลื่อน',
    englishMeaning:
        'A snake chasing and biting can represent friction with someone you see often, such as a neighbor.',
    numbers: ['55', '66', '568'],
    // https://www.sanook.com/horoscope/229821/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่างูไล่แต่ไม่กัด',
    englishTitle: 'Chased by a snake without a bite',
    terms: ['งูไล่แต่ไม่กัด', 'งูไล่ตามแต่ไม่กัด', 'งูไล่ไม่กัด'],
    meaning:
        'เมื่อหนีงูแล้วไม่ถูกกัด บางตำรามองว่าความสัมพันธ์จะพัฒนา หรือเรื่องงานที่กังวลจะมีคนมาช่วยแบ่งเบา',
    englishMeaning:
        'Escaping without a bite may suggest a closer relationship or support from colleagues.',
    numbers: ['54', '60', '764'],
    // https://www.sanook.com/horoscope/229821/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่างูไล่',
    englishTitle: 'Snake chase',
    terms: ['งูไล่', 'งูไล่ตาม', 'งูตาม', 'chased by a snake'],
    meaning:
        'การวิ่งหนีงูมักโยงกับความลังเลเรื่องหัวใจ อาจมีความรู้สึกที่ต้องตัดสินใจว่าจะบอกออกไปหรือเก็บไว้',
    englishMeaning:
        'Running from a snake may reflect a choice about sharing your feelings.',
    numbers: ['56', '65', '52'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูหลายตัว',
    englishTitle: 'Many snakes',
    terms: [
      'งูหลายตัว',
      'งูเยอะ',
      'ฝูงงู',
      'งูเต็มบ้าน',
      'งูหลายๆตัว',
      'snakes',
    ],
    meaning:
        'งูที่ปรากฏพร้อมกันหลายตัวมีคำอ่านหนึ่งว่า คนที่ไม่ได้เจอกันนานอาจติดต่อมาพร้อมเรื่องน่ายินดี',
    englishMeaning:
        'A group of snakes may stand for a welcome message from a distant relative or friend.',
    numbers: ['79', '24', '20'],
    // https://dream.thdata.co/many-snakes/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูเหลือม',
    englishTitle: 'Python',
    terms: ['งูเหลือม', 'งูหลาม'],
    meaning:
        'ตำราผูกงูเหลือมกับทรัพย์ที่ส่งต่อกันในครอบครัว อีกความหมายหนึ่งคือมีคนเริ่มสนใจในตัวคุณ',
    englishMeaning:
        'A python is linked to family wealth or someone taking a romantic interest in you.',
    numbers: ['59', '45', '559'],
    // https://dream.thdata.co/python/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูดำ',
    englishTitle: 'Black snake',
    terms: ['งูดำ', 'งูสีดำ', 'งูตัวดำ'],
    meaning:
        'งูสีเข้มมักเป็นภาพเตือนให้สังเกตสิ่งรอบตัว ความหมายยังขึ้นกับว่างูเข้ามาคุกคามหรือเพียงอยู่ห่าง ๆ',
    englishMeaning:
        'A dark snake traditionally invites caution. Its behavior matters as much as its color.',
    numbers: ['45', '54', '74'],
    // https://dream.thdata.co/black-snake/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูทอง',
    englishTitle: 'Golden snake',
    terms: ['งูทอง', 'งูสีทอง', 'งูตัวสีทอง'],
    meaning:
        'สีทองทำให้งูในฝันมีความหมายในทางมงคล ทั้งการพบคนที่เข้ากันได้และการได้รับสิ่งที่มีค่า',
    englishMeaning:
        'Gold adds an auspicious note to a snake dream, suggesting a compatible partner or a treasured gift.',
    numbers: ['56', '65', '59'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่าฆ่างู',
    englishTitle: 'Killing a snake',
    terms: ['ฆ่างู', 'ตีงูตาย', 'ตีงูจนตาย'],
    meaning:
        'การจัดการกับงูได้ในฝันมักสื่อถึงการผ่านเรื่องที่เคยคิดว่ายาก หรือกล้าตัดสินใจในสิ่งที่ค้างคามานาน',
    englishMeaning:
        'Overcoming a snake can symbolize resolving a difficult problem or making a long-delayed decision.',
    numbers: ['56', '65', '50'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นช้าง',
    englishTitle: 'Elephant',
    terms: ['ช้าง', 'ช้างใหญ่', 'ช้างหลายตัว'],
    meaning:
        'ช้างเป็นสัญลักษณ์ของบารมี ความฝันนี้มักโยงกับการได้รับความไว้วางใจจากผู้ใหญ่ให้รับหน้าที่สำคัญ',
    englishMeaning:
        'An elephant is associated with the backing of an influential person and greater responsibility.',
    numbers: ['91', '19', '39'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นช้างเผือก',
    englishTitle: 'White elephant',
    terms: ['ช้างเผือก', 'ช้างขาว'],
    meaning:
        'ช้างเผือกเป็นของหายาก ในคำทำนายจึงเปรียบกับโอกาสพิเศษหรือของที่มีคุณค่าทางใจ',
    englishMeaning:
        'A rare white elephant represents an unusual opportunity or a gift of lasting value.',
    numbers: ['91', '19', '99'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นปลา',
    englishTitle: 'Fish',
    terms: ['ปลา', 'ฝูงปลา', 'ปลาตัวใหญ่', 'ปลาว่ายน้ำ'],
    meaning:
        'ปลาในน้ำใสมักทำให้นึกถึงความอุดมสมบูรณ์ ตำราเชื่อมภาพนี้กับสิ่งที่เลี้ยงดูครอบครัวและผลจากการทำงาน',
    englishMeaning:
        'Fish swimming in clear water symbolize abundance and the rewards of everyday work.',
    numbers: ['38', '83', '08'],
    // https://toolsiam.com/dream/fish
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่าจับปลาได้',
    englishTitle: 'Catching fish',
    terms: ['จับปลา', 'ได้ปลา', 'ตกปลา', 'จับปลาได้', 'หาปลา', 'caught a fish'],
    meaning:
        'ปลาที่จับขึ้นมาได้เปรียบกับสิ่งที่คว้าไว้ทัน เช่น ได้รับของฝากหรือเห็นผลจากการลงแรง',
    englishMeaning:
        'Holding a catch may represent a tangible reward or an unexpected gift.',
    numbers: ['08', '80', '18'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นปลาตาย',
    englishTitle: 'Dead fish',
    terms: ['ปลาตาย', 'ปลาลอยตาย'],
    meaning:
        'ปลาที่หยุดว่ายชวนให้กลับไปมองโอกาสที่อาจหลุดมือ โดยเฉพาะเรื่องที่รอคำตอบจากเรา',
    englishMeaning:
        'A lifeless fish can symbolize a missed opportunity or a decision left too long.',
    numbers: ['08', '80', '40'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นเต่า',
    englishTitle: 'Turtle',
    terms: ['เต่า', 'tortoise'],
    meaning:
        'ภาพเต่าก้าวช้าแต่มีเกราะป้องกันตัว มักใช้แทนความมั่นคงที่ค่อย ๆ สร้างและอยู่ได้นาน',
    englishMeaning:
        'A turtle symbolizes the security that grows from steady, patient effort.',
    numbers: ['48', '84', '88'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นกวาง',
    englishTitle: 'Deer',
    terms: ['กวาง', 'ลูกกวาง'],
    meaning:
        'กวางสื่อถึงความอ่อนโยนในการผูกมิตร บางคำทำนายยังเชื่อมกับการพบสิ่งดีระหว่างเดินทาง',
    englishMeaning:
        'A deer can represent a gentle connection or a pleasant encounter on a journey.',
    numbers: ['27', '72', '57'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นแมว',
    englishTitle: 'Cat',
    terms: ['แมว', 'ลูกแมว', 'น้องแมว', 'kitten'],
    meaning:
        'แมวที่เคลื่อนไหวเงียบ ๆ มักแทนเรื่องที่ยังไม่ได้เล่าให้กันฟัง ลองนึกถึงสิ่งที่คุณสังเกตเห็นแต่ยังไม่แน่ใจ',
    englishMeaning:
        'A quiet cat may stand for an unspoken secret or a detail that has caught your attention.',
    numbers: ['37', '73', '07'],
    // https://toolsiam.com/dream/cat
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นสุนัข',
    englishTitle: 'Dog',
    terms: ['สุนัข', 'หมา', 'น้องหมา', 'ลูกหมา', 'puppy'],
    meaning:
        'สุนัขมักแทนเพื่อนสนิทและความไว้วางใจ อารมณ์ของสุนัขในฝันอาจชวนให้นึกถึงสิ่งที่เกิดขึ้นในกลุ่มเพื่อน',
    englishMeaning:
        'Dogs often stand for friendship. The mood of the dog may mirror trust within your circle.',
    numbers: ['41'],
    // https://toolsiam.com/dream
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่าหมากัด',
    englishTitle: 'Dog bite',
    terms: [
      'หมากัด',
      'สุนัขกัด',
      'หมามากัด',
      'ถูกสุนัขกัด',
      'dog bit',
      'bitten by a dog',
    ],
    meaning:
        'คำทำนายมองเรื่องนี้เป็นสัญญาณให้รอบคอบกับการรับปากแทนคนสนิท โดยเฉพาะเรื่องที่มีค่าใช้จ่ายตามมา',
    englishMeaning:
        'A dog bite is read as a reminder to consider the cost of promises made for a friend.',
    numbers: ['11', '18', '69'],
    // https://www.sanook.com/horoscope/208805/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นหมาสองตัว',
    englishTitle: 'Two dogs',
    terms: ['หมา2ตัว', 'หมาสองตัว', 'สุนัขสองตัว', 'สุนัข2ตัว'],
    meaning:
        'สุนัขที่มาเป็นคู่มักโยงกับการพบคนรู้ใจ หรือมีสมาชิกใหม่เข้ามาเติมความคึกคักในบ้าน',
    englishMeaning:
        'Two dogs may suggest a new companion or a new member of the household.',
    numbers: ['18', '21', '81'],
    // https://www.sanook.com/horoscope/208805/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นนก',
    englishTitle: 'Bird',
    terms: ['นก', 'ฝูงนก', 'นกบิน'],
    meaning:
        'นกที่บินมาจากที่ไกลเป็นภาพแทนข่าวสาร หรือความปรารถนาที่จะออกไปทำสิ่งใหม่อย่างอิสระ',
    englishMeaning:
        'A bird in flight can represent news from afar or a wish for more freedom.',
    numbers: ['15', '51', '05'],
    // https://toolsiam.com/dream/bird
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นจระเข้',
    englishTitle: 'Crocodile',
    terms: ['จระเข้', 'จรเข้', 'จระเข้ไล่', 'alligator'],
    meaning:
        'จระเข้ที่ซ่อนตัวในน้ำเปรียบกับเรื่องที่มองไม่เห็นในทันที ตำราชวนให้ระวังความขัดแย้งและของมีค่า',
    englishMeaning:
        'A crocodile beneath the surface suggests hidden tensions or a need to keep belongings safe.',
    numbers: ['76', '207', '552'],
    // https://dream.thdata.co/crocodile/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นเสือ',
    englishTitle: 'Tiger',
    terms: ['เสือ', 'เสือโคร่ง', 'เสือไล่'],
    meaning:
        'เสือสื่อถึงอำนาจและความกล้ารับมือกับเรื่องท้าทาย ตำรามักผูกกับหน้าที่ใหม่ที่ต้องตัดสินใจมากขึ้น',
    englishMeaning:
        'A tiger symbolizes the courage to take on a more demanding role.',
    numbers: ['34', '30', '349'],
    // https://dream.thdata.co/tiger/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นสิงโต',
    englishTitle: 'Lion',
    terms: ['สิงโต', 'ราชสีห์'],
    meaning:
        'สิงโตมักแทนคนที่เป็นผู้นำ การพบสิงโตในฝันจึงโยงกับการได้เป็นคนกำหนดทิศทางของงาน',
    englishMeaning:
        'A lion represents leadership and the chance to set a direction for others.',
    numbers: ['15', '55', '745'],
    // https://dream.thdata.co/lion/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นไก่',
    englishTitle: 'Chicken',
    terms: ['ไก่', 'แม่ไก่', 'ไก่ตัวผู้', 'rooster'],
    meaning:
        'ตามความเชื่อ ไก่ที่เข้ามาในฝันอาจสื่อถึงของมีค่าหรือข่าวเรื่องรายรับที่มีคนนำมาบอก',
    englishMeaning:
        'A chicken may stand for a gift or news about income carried by someone else.',
    numbers: ['19', '09', '209'],
    // https://dream.thdata.co/chicken/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นกุ้ง',
    englishTitle: 'Shrimp',
    terms: ['กุ้ง', 'จับกุ้ง', 'prawn'],
    meaning:
        'บางตำราตีความกุ้งว่าเกี่ยวกับการค้าขาย โดยเฉพาะโอกาสที่มาจากคนรู้จักซึ่งอยู่ห่างไกล',
    englishMeaning:
        'Shrimp are linked to trade and opportunities through distant acquaintances.',
    numbers: ['15', '57', '715'],
    // https://dream.thdata.co/shrimp/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นตัวเงินตัวทอง',
    englishTitle: 'Monitor lizard',
    terms: ['ตัวเงินตัวทอง', 'เหี้ย', 'ตะกวด'],
    meaning:
        'ตัวเงินตัวทองมักถูกอ่านว่าเป็นแขกที่พาเรื่องน่ายินดีมาสู่บ้าน ทั้งเรื่องคนในครอบครัวและทรัพย์ที่ได้มาโดยไม่คาดคิด',
    englishMeaning:
        'A monitor lizard can represent an unexpected gain or good news for the household.',
    numbers: ['137', '341', '239'],
    // https://dream.thdata.co/monitor-lizard/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นตุ๊กแก',
    englishTitle: 'Gecko',
    terms: ['ตุ๊กแก', 'ตุ๊กแกร้อง'],
    meaning:
        'ความเชื่อเรื่องตุ๊กแกผูกกับข่าวที่ได้ยินจากผู้อื่น เพื่อนอาจนำโอกาสเรื่องงานหรือรายได้มาให้รู้จัก',
    englishMeaning:
        'A gecko suggests that a friend may bring word of a job or another opportunity.',
    numbers: ['39', '17', '344'],
    // https://dream.thdata.co/gecko/
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันเห็นน้ำใส',
    englishTitle: 'Clear water',
    terms: ['น้ำใส', 'น้ำใสสะอาด', 'น้ำใสไหลเย็น', 'แม่น้ำใส'],
    meaning:
        'น้ำที่ใสจนมองเห็นสิ่งข้างใต้สื่อถึงความสบายใจ เรื่องที่ยังติดขัดอาจเริ่มมองเห็นทางออก',
    englishMeaning:
        'Clear water suggests peace of mind and a clearer path through a difficult situation.',
    numbers: ['17', '22', '259'],
    // https://dream.thdata.co/water/
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันเห็นน้ำขุ่น',
    englishTitle: 'Muddy water',
    terms: ['น้ำขุ่น', 'น้ำสกปรก', 'น้ำดำ', 'น้ำไม่ใส', 'murky water'],
    meaning:
        'น้ำขุ่นจนมองไม่เห็นทางมักใช้แทนสถานการณ์ที่ยังคลุมเครือ ลองให้เวลากับเรื่องที่ยังมีข้อมูลไม่พอ',
    englishMeaning:
        'Cloudy water is associated with uncertainty and the wish to see a situation more clearly.',
    numbers: ['22', '25', '29'],
    // https://dream.thdata.co/water/
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันว่าน้ำท่วม',
    englishTitle: 'Flood',
    terms: ['น้ำท่วม', 'น้ำท่วมบ้าน', 'น้ำป่า', 'น้ำหลาก', 'flooding'],
    meaning:
        'แม้ภาพน้ำเอ่อล้นจะดูน่ากังวล บางตำรากลับใช้สายน้ำที่ไหลเข้ามาเป็นภาพแทนทรัพย์ที่เข้าบ้าน',
    englishMeaning:
        'In one traditional reading, rising water stands for resources flowing into the home.',
    numbers: ['02', '20', '28'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันว่าจมน้ำ',
    englishTitle: 'Drowning',
    terms: ['จมน้ำ', 'ตกน้ำ', 'น้ำท่วมตัว', 'drown'],
    meaning:
        'ฝันนี้มีทั้งคำอ่านเรื่องภาระที่หนักใจและช่วงเปลี่ยนผ่าน ลองนึกว่าตอนท้ายฝันมีใครช่วยให้ขึ้นจากน้ำได้หรือไม่',
    englishMeaning:
        'Being underwater may reflect pressure or a period of change. The ending can shape the reading.',
    numbers: ['63', '44', '408'],
    // https://dream.thdata.co/drowning/
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันว่าฝนตก',
    englishTitle: 'Rain',
    terms: ['ฝนตก', 'ฝน', 'ฝนตกหนัก', 'ฝนพรำ', 'raining'],
    meaning:
        'ฝนที่ตกลงบนดินแห้งมักสื่อถึงการเริ่มต้นอีกครั้ง หรือความโล่งใจเมื่อสิ่งที่รอคอยมาถึง',
    englishMeaning:
        'Rain on dry ground represents relief and the chance to start afresh.',
    numbers: ['25', '52', '22'],
    // https://toolsiam.com/dream/rain
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันเห็นไฟ',
    englishTitle: 'Fire',
    terms: ['ไฟ', 'เปลวไฟ', 'กองไฟ', 'flame'],
    meaning:
        'ไฟที่ควบคุมได้มักสื่อถึงแรงผลักดันและการเป็นที่ยอมรับ แต่ไฟที่ลามออกไปชวนให้นึกถึงปัญหาที่กำลังขยายตัว',
    englishMeaning:
        'A steady flame represents energy and recognition. Spreading flames suggest a situation growing beyond control.',
    numbers: ['17', '71', '37'],
    // https://toolsiam.com/dream/fire
  ),
  DreamEntry(
    category: DreamCategory.nature,
    title: 'ฝันว่าไฟไหม้',
    englishTitle: 'Blazing fire',
    terms: ['ไฟไหม้', 'เพลิงไหม้', 'ไฟลุก', 'ไฟลาม', 'blaze'],
    meaning:
        'บางตำรานับไฟที่ลุกสว่างเป็นฝันกลับ ใช้ภาพแสงที่แรงขึ้นแทนความก้าวหน้าของสิ่งที่กำลังทำ',
    englishMeaning:
        'Some traditions read a bright blaze as a reversal, a sign of progress despite a frightening scene.',
    numbers: ['09', '90', '97'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันว่าไฟไหม้บ้าน',
    englishTitle: 'House on fire',
    terms: [
      'ไฟไหม้บ้าน',
      'บ้านไฟไหม้',
      'บ้านถูกไฟไหม้',
      'บ้านไหม้',
      'house fire',
    ],
    meaning:
        'ตามการตีความแบบฝันกลับ บ้านที่มีเปลวไฟล้อมอาจสื่อถึงความรุ่งเรืองของครอบครัวและการเปลี่ยนแปลงในบ้าน',
    englishMeaning:
        'In a traditional reversal, a burning house can stand for a family entering a more prosperous chapter.',
    numbers: ['09', '90', '94'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันเห็นบ้านใหม่',
    englishTitle: 'New house',
    terms: [
      'บ้านใหม่',
      'บ้านหลังใหม่',
      'ได้บ้านใหม่',
      'ขึ้นบ้านใหม่',
      'ย้ายบ้าน',
      'new home',
    ],
    meaning:
        'บ้านหลังใหม่มักแทนชีวิตบทใหม่ อาจเป็นพื้นที่ให้ตัดสินใจด้วยตัวเองมากขึ้น หรือเริ่มสร้างความมั่นคงให้ครอบครัว',
    englishMeaning:
        'A new house represents a fresh chapter and a chance to build stability on your own terms.',
    numbers: ['46', '64', '14'],
    // https://toolsiam.com/dream/new-house
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันว่าซ่อมบ้านเก่า',
    englishTitle: 'Restoring an old house',
    terms: [
      'ซ่อมบ้านเก่า',
      'ปรับปรุงบ้านเก่า',
      'รีโนเวทบ้านเก่า',
      'บ้านเก่าซ่อมใหม่',
    ],
    meaning:
        'การซ่อมแซมบ้านเดิมชวนให้นึกถึงการกลับไปแก้สิ่งที่เคยพลาด หรือค่อย ๆ สร้างความไว้ใจกันขึ้นมาอีกครั้ง',
    englishMeaning:
        'Repairing a former home can symbolize making amends or rebuilding trust.',
    numbers: ['14', '46', '146'],
    // https://www.sanook.com/horoscope/335738/
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันเห็นบ้านเก่าทรุดโทรม',
    englishTitle: 'Run-down childhood home',
    terms: [
      'บ้านเก่าทรุดโทรม',
      'บ้านเก่าพัง',
      'บ้านเก่าผุพัง',
      'บ้านเก่าที่ทรุดโทรม',
    ],
    meaning:
        'ส่วนของบ้านที่พังไปตามเวลาอาจแทนเรื่องที่ปล่อยค้างมานาน โดยเฉพาะความเหนื่อยใจที่ยังไม่ได้เล่าให้ใครฟัง',
    englishMeaning:
        'A neglected home can represent an unresolved worry or tiredness that has been building over time.',
    numbers: ['14', '89', '489'],
    // https://www.sanook.com/horoscope/335738/
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันว่าหลงทาง',
    englishTitle: 'Lost on a journey',
    terms: [
      'หลงทาง',
      'หาทางกลับบ้านไม่เจอ',
      'หลงป่า',
      'ทางออกไม่เจอ',
      'lost my way',
    ],
    meaning:
        'การจำทางกลับไม่ได้มักเกี่ยวกับช่วงที่มีทางเลือกหลายทาง แต่ยังไม่แน่ใจว่าอยากไปทางไหน',
    englishMeaning:
        'Losing your way may reflect a decision where none of the options feels quite right yet.',
    numbers: ['03', '30', '43'],
    // https://toolsiam.com/dream/lost
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันว่าเดินทางไกล',
    englishTitle: 'Long journey',
    terms: ['เดินทางไกล', 'เดินทาง', 'ไปต่างประเทศ', 'ไปเที่ยว', 'travel'],
    meaning:
        'การออกเดินทางไกลสื่อถึงการเปลี่ยนจังหวะชีวิต ถ้าในฝันไปถึงที่หมายได้ง่าย ตำรามักอ่านว่าเป็นการเปลี่ยนแปลงที่ราบรื่น',
    englishMeaning:
        'A smooth journey is associated with an easy transition into a different stage of life.',
    numbers: ['69', '96', '16'],
    // https://toolsiam.com/dream/travel
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันว่าขับรถ',
    englishTitle: 'Driving a car',
    terms: ['ขับรถ', 'ขับรถยนต์', 'ขับรถไปเที่ยว', 'driving'],
    meaning:
        'การอยู่หลังพวงมาลัยมักโยงกับการย้ายหน้าที่หรือการไปทำงานต่างถิ่น เส้นทางในฝันอาจสะท้อนความพร้อมที่จะรับการเปลี่ยนแปลง',
    englishMeaning:
        'Driving can represent a change of role or a move. The road may reflect how prepared you feel.',
    numbers: ['77', '78', '378'],
    // https://dream.thdata.co/driving/
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันว่ารถชน',
    englishTitle: 'Car crash',
    terms: ['รถชน', 'รถคว่ำ', 'ขับรถชน', 'โดนรถชน', 'รถชนกัน', 'car accident'],
    meaning:
        'รถที่ชนกันในฝันมักใช้เล่าถึงแผนที่สะดุดหรือเรื่องที่มาชนกันในเวลาเดียว ทั้งงานและความสัมพันธ์',
    englishMeaning:
        'A collision can symbolize conflicting plans or worries in different parts of life arriving at once.',
    numbers: ['37', '38', '387'],
    // https://dream.thdata.co/car-crash/
  ),
  DreamEntry(
    category: DreamCategory.places,
    title: 'ฝันว่านั่งเรือ',
    englishTitle: 'Boat ride',
    terms: ['นั่งเรือ', 'พายเรือ', 'ล่องเรือ', 'ลงเรือ', 'เรือ', 'boat'],
    meaning:
        'เรือพาข้ามจากฝั่งหนึ่งไปอีกฝั่งหนึ่ง จึงมักแทนการได้เดินทางหรือแผนที่เริ่มขยับไปข้างหน้า',
    englishMeaning:
        'A boat crossing the water suggests a journey or a plan finally getting underway.',
    numbers: ['58', '51', '571'],
    // https://dream.thdata.co/boat/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นเด็กทารก',
    englishTitle: 'Baby',
    terms: [
      'เด็กทารก',
      'เด็ก',
      'ทารก',
      'เด็กเล็ก',
      'เด็กแรกเกิด',
      'เด็กน้อย',
      'infant',
      'child',
    ],
    meaning:
        'เด็กเล็กเป็นภาพของสิ่งที่เพิ่งเริ่มต้นและยังต้องดูแล อาจเป็นงานใหม่หรือความสัมพันธ์ที่เพิ่งก่อตัว',
    englishMeaning:
        'A baby can stand for a new project or relationship that needs time and care.',
    numbers: ['13', '31', '01'],
    // https://toolsiam.com/dream/baby
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าอุ้มเด็ก',
    englishTitle: 'Holding a baby',
    terms: [
      'อุ้มเด็ก',
      'อุ้มทารก',
      'อุ้มลูก',
      'ได้อุ้มเด็ก',
      'อุ้มเด็กทารก',
      'holding a child',
    ],
    meaning:
        'การได้โอบอุ้มเด็กในฝันมักเชื่อมกับการเปิดใจรับความผูกพันใหม่ ทั้งกับคนรักและสมาชิกในครอบครัว',
    englishMeaning:
        'Cradling a child may represent making room for a new bond in love or family life.',
    numbers: ['17', '13', '313'],
    // https://dream.thdata.co/hold-baby/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นเด็กผู้ชาย',
    englishTitle: 'Young boy',
    terms: ['เด็กผู้ชาย', 'เด็กชาย', 'ลูกผู้ชาย', 'boy'],
    meaning:
        'ตำราบางเล่มโยงเด็กชายกับชื่อเสียงที่ขยายวงออกไป คนที่ไม่เคยรู้จักอาจเริ่มเห็นผลงานของคุณ',
    englishMeaning:
        'A young boy may symbolize your work becoming visible to a wider audience.',
    numbers: ['64', '45', '562'],
    // https://dream.thdata.co/see-boy/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าท้อง',
    englishTitle: 'Being pregnant',
    terms: [
      'ท้อง',
      'ตั้งท้อง',
      'ท้องโต',
      'ตั้งครรภ์',
      'มีลูกในท้อง',
      'ตัวเองท้อง',
      'pregnant',
      'pregnancy',
    ],
    meaning:
        'การตั้งครรภ์ในฝันมักแทนสิ่งที่กำลังบ่มเพาะ อาจเป็นแผนที่ยังไม่บอกใครหรือหน้าที่ที่ต้องดูแลไปอีกระยะ',
    englishMeaning:
        'Pregnancy is traditionally read as an idea taking shape or a new responsibility developing over time.',
    numbers: ['07', '70', '79'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นคนท้อง',
    englishTitle: 'Seeing someone pregnant',
    terms: [
      'คนท้อง',
      'ผู้หญิงท้อง',
      'เพื่อนท้อง',
      'หญิงตั้งครรภ์',
      'คนตั้งครรภ์',
      'pregnant woman',
    ],
    meaning:
        'การเห็นคนอื่นตั้งครรภ์มักสื่อถึงการเริ่มต้นบางอย่างในวงคนใกล้ตัว เช่น งานใหม่หรือความเปลี่ยนแปลงในบ้าน',
    englishMeaning:
        'Seeing another person expecting a baby can symbolize a new beginning in your circle.',
    numbers: ['07', '70', '76'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าได้ลูกแฝด',
    englishTitle: 'Twins',
    terms: ['ลูกแฝด', 'ท้องแฝด', 'คลอดลูกแฝด', 'เด็กแฝด', 'แฝด'],
    meaning:
        'ภาพเด็กสองคนที่มาพร้อมกันมักอ่านว่าอาจมีเรื่องให้ยินดีมากกว่าหนึ่งเรื่องในช่วงเดียวกัน',
    englishMeaning:
        'Twins are associated with two reasons to celebrate arriving together.',
    numbers: ['22', '11', '12'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นแฟนเก่า',
    englishTitle: 'Former partner',
    terms: [
      'แฟนเก่า',
      'คนรักเก่า',
      'คนรักเดิม',
      'ถ่านไฟเก่า',
      'อดีตคนรัก',
      'ex boyfriend',
      'ex girlfriend',
      'ex partner',
    ],
    meaning:
        'การได้เจอคนรักเก่าในฝันมีคำอ่านว่าเรื่องที่เคยหนักใจเริ่มคลี่คลาย หรือคุณเริ่มมองความทรงจำนั้นด้วยความรู้สึกที่เบาลง',
    englishMeaning:
        'A former partner may represent relief from an old worry or a memory losing its sting.',
    numbers: ['86', '32', '983'],
    // https://dream.thdata.co/ex-lover/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าทะเลาะกับแฟน',
    englishTitle: 'Arguing with a partner',
    terms: [
      'ทะเลาะกับแฟน',
      'ทะเลาะกับคนรัก',
      'ทะเลาะกับสามี',
      'ทะเลาะกับภรรยา',
      'แฟนทะเลาะ',
    ],
    meaning:
        'บางตำรามองว่าการได้เถียงกันในฝันกลับสื่อถึงความเข้าใจกัน ส่วนเรื่องดีที่ตามมามักมาจากการลงมือเอง',
    englishMeaning:
        'An argument is sometimes read in reverse as a chance to reach understanding through your own efforts.',
    numbers: ['45', '75', '256'],
    // https://dream.thdata.co/argue-lover/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นเพื่อนเก่า',
    englishTitle: 'Old friend',
    terms: [
      'เพื่อนเก่า',
      'เพื่อนสมัยเรียน',
      'เพื่อนวัยเด็ก',
      'เพื่อนเก่าสมัยเรียน',
      'school friend',
    ],
    meaning:
        'การพบเพื่อนเก่าอาจชวนให้นึกถึงตัวเราในช่วงที่เคยอยู่ด้วยกัน หรือเรื่องที่ยังอยากกลับไปคุยให้จบ',
    englishMeaning:
        'A friend from the past can bring back a former version of yourself or an unfinished conversation.',
    numbers: ['36', '63', '91'],
    // https://dream.thdata.co/old-friend/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นคนแปลกหน้า',
    englishTitle: 'Stranger',
    terms: [
      'คนแปลกหน้า',
      'คนไม่รู้จัก',
      'คนที่ไม่รู้จัก',
      'ชายแปลกหน้า',
      'unknown person',
    ],
    meaning:
        'คนที่ไม่รู้จักอาจแทนมุมหนึ่งของตัวเองที่เพิ่งค้นพบ หรือบทบาทที่ยังไม่คุ้นเคย',
    englishMeaning:
        'An unfamiliar face may stand for an aspect of yourself that you are just discovering.',
    numbers: ['05', '50', '45'],
    // https://toolsiam.com/dream/stranger
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นผู้สูงอายุ',
    englishTitle: 'Elder',
    terms: [
      'ผู้สูงอายุ',
      'คนแก่',
      'คนชรา',
      'ผู้เฒ่า',
      'คนสูงวัย',
      'old person',
    ],
    meaning:
        'คนสูงวัยในฝันมักสื่อถึงคำแนะนำจากผู้มีประสบการณ์ ลองนึกว่าท่านพูดถึงเรื่องใดเป็นพิเศษ',
    englishMeaning:
        'An elder can represent guidance. A conversation in the dream may be the most memorable detail.',
    numbers: ['07', '70', '97'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันเห็นคนที่เสียไปแล้ว',
    englishTitle: 'Someone who passed away',
    terms: [
      'คนตาย',
      'คนเสียชีวิต',
      'ผู้เสียชีวิต',
      'คนที่เสียไปแล้ว',
      'คนที่ตายไปแล้ว',
      'ญาติที่เสีย',
      'ญาติผู้ล่วงลับ',
      'ผู้ล่วงลับ',
      'คนตายแล้ว',
      'ศพ',
      'dead person',
    ],
    meaning:
        'การพบคนที่จากไปมักเป็นช่วงให้ระลึกถึงสิ่งที่เคยทำร่วมกัน ในบางครอบครัวถือเป็นโอกาสทำบุญอุทิศให้ผู้ล่วงลับ',
    englishMeaning:
        'Meeting someone who has passed away can invite remembrance. Some families make merit in their memory.',
    numbers: ['04', '40', '45'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าแม่เสียชีวิต',
    englishTitle: 'Losing your mother',
    terms: ['แม่ตาย', 'แม่เสีย', 'แม่เสียชีวิต', 'คุณแม่จากไป', 'mother died'],
    meaning:
        'ฝันที่ทำให้ใจหายนี้มีอีกคำอ่านว่า คนในบ้านอาจมีข่าวน่ายินดีหรือกำลังเริ่มต้นบางอย่างร่วมกัน',
    englishMeaning:
        'This upsetting dream is sometimes read in reverse as family news or a fresh start together.',
    numbers: ['19', '97', '917'],
    // https://dream.thdata.co/dead-mother/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าพ่อเสียชีวิต',
    englishTitle: 'Losing your father',
    terms: ['พ่อตาย', 'พ่อเสีย', 'พ่อเสียชีวิต', 'คุณพ่อจากไป', 'father died'],
    meaning:
        'ตำราใช้ภาพพ่อแทนแรงสนับสนุน การสูญเสียในฝันจึงอาจอ่านกลับเป็นการได้คนช่วยในช่วงที่งานกำลังเปลี่ยน',
    englishMeaning:
        'A father symbolizes support. His loss in a dream can be read in reverse as help during a change at work.',
    numbers: ['13', '55', '304'],
    // https://dream.thdata.co/dead-father/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่ามีคนบอกเลข',
    englishTitle: 'Someone telling you a number',
    terms: [
      'บอกเลข',
      'คนบอกหวย',
      'บอกหวย',
      'มีคนมาบอกเลข',
      'คนให้เลข',
      'คนมาบอกหวย',
      'บอกเลขหวย',
    ],
    meaning:
        'ความเชื่อพื้นบ้านให้ความสำคัญกับตัวเลขที่ได้ยินชัดในฝัน ตัวเลขในตำราอาจต่างจากตัวเลขที่คุณจำได้',
    englishMeaning:
        'Folklore places significance on numbers heard clearly in a dream. They may differ from the examples in the text.',
    numbers: ['19', '91', '99'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นพระสงฆ์',
    englishTitle: 'Buddhist monk',
    terms: [
      'พระสงฆ์',
      'พระ',
      'หลวงพ่อ',
      'พระภิกษุ',
      'พระหลายรูป',
      'พระให้พร',
      'monk',
    ],
    meaning:
        'คนไทยมักถือการพบพระในฝันเป็นเรื่องมงคล โดยเฉพาะการได้ฟังคำแนะนำที่ทำให้มองปัญหาเบาลง',
    englishMeaning:
        'A monk is associated with kind guidance that puts a worry into perspective.',
    numbers: ['89', '98', '09'],
    // https://toolsiam.com/dream/monk
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นพระบิณฑบาต',
    englishTitle: 'Monks on alms round',
    terms: [
      'พระบิณฑบาต',
      'พระมาบิณฑบาต',
      'พระสงฆ์บิณฑบาต',
      'พระเดินบิณฑบาต',
      'ใส่บาตร',
      'ตักบาตร',
    ],
    meaning:
        'ภาพพระออกบิณฑบาตมักเชื่อมโยงกับความเมตตา ทั้งโอกาสที่จะได้แบ่งปันและได้รับน้ำใจกลับมา',
    englishMeaning:
        'The alms round represents generosity and kindness exchanged within a community.',
    numbers: ['08', '80', '85'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นวัด',
    englishTitle: 'Temple',
    terms: ['วัด', 'ไปวัด', 'เข้าวัด', 'เดินเข้าวัด', 'โบสถ์'],
    meaning:
        'วัดในฝันมักแทนที่พักใจ อาจหมายถึงการได้พบคนหรือสถานที่ที่ทำให้กลับมาตั้งหลักได้',
    englishMeaning:
        'A temple may symbolize finding a place or person that helps you regain your footing.',
    numbers: ['39', '93', '33'],
    // https://toolsiam.com/dream/temple
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นพญานาค',
    englishTitle: 'Naga',
    terms: ['พญานาค', 'พยานาค', 'นาค', 'serpent deity'],
    meaning:
        'พญานาคเป็นผู้พิทักษ์ในคติพื้นบ้าน ฝันนี้จึงมักโยงกับการคุ้มครอง การได้พบคู่ หรือผู้ใหญ่มอบโอกาสให้',
    englishMeaning:
        'As a guardian in local folklore, the Naga is associated with protection, partnership and patronage.',
    numbers: ['65', '59', '665'],
    // https://dream.thdata.co/naga/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นพระพรหม',
    englishTitle: 'Brahma',
    terms: ['พระพรหม', 'ท้าวมหาพรหม', 'พรหมสี่หน้า'],
    meaning:
        'ตามความเชื่อ การได้เห็นพระพรหมเป็นนิมิตที่ให้กำลังใจในช่วงที่ต้องการความคุ้มครอง',
    englishMeaning:
        'Brahma is traditionally associated with protection at a time when reassurance is needed.',
    numbers: ['49', '94', '44'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นท้าวเวสสุวรรณ',
    englishTitle: 'Vessavana',
    terms: ['ท้าวเวสสุวรรณ', 'ท้าวเวส', 'ท้าวเวสสุวัน', 'เวสสุวรรณ'],
    meaning:
        'ท้าวเวสสุวรรณมีบทบาทเป็นผู้พิทักษ์ จึงมักตีความว่าอุปสรรคเริ่มถอยห่างและมีสิ่งดีเข้ามาแทน',
    englishMeaning:
        'This guardian is associated with obstacles receding and a change in fortune.',
    numbers: ['59', '95', '99'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันว่าทำบุญ',
    englishTitle: 'Making merit',
    terms: ['ทำบุญ', 'ถวายสังฆทาน', 'ถวายทาน', 'ทำสังฆทาน', 'บริจาค', 'merit'],
    meaning:
        'การได้ทำบุญในฝันสื่อถึงผลจากความดีที่เคยทำ บางคนอ่านว่าเรื่องที่พยายามอยู่จะเดินหน้าต่อได้ง่ายขึ้น',
    englishMeaning:
        'Making merit can represent past kindness helping a present undertaking go smoothly.',
    numbers: ['09', '90', '59'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันว่าได้รับน้ำมนต์',
    englishTitle: 'Blessed water',
    terms: ['น้ำมนต์', 'รดน้ำมนต์', 'พรมน้ำมนต์', 'อาบน้ำมนต์', 'holy water'],
    meaning:
        'น้ำมนต์ในฝันมักเป็นสัญลักษณ์ของการปล่อยเรื่องหนักใจไว้ข้างหลัง แล้วเริ่มวันใหม่ด้วยใจที่เบาขึ้น',
    englishMeaning:
        'Blessed water represents letting a difficult period go and starting anew.',
    numbers: ['02', '20', '29'],
    // https://www.maneedee.com/astrology/popular-dreams-lucky-numbers/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นผี',
    englishTitle: 'Ghost',
    terms: ['ผี', 'ผีหลอก', 'โดนผีหลอก', 'ผีไล่', 'วิญญาณ', 'spirit'],
    meaning:
        'คำอ่านเรื่องผีมีทั้งด้านที่เรื่องหนักใจกำลังผ่านไป และด้านที่เตือนให้ระวังคำพูดเมื่อต้องคุยเรื่องละเอียดอ่อน',
    englishMeaning:
        'Ghosts may symbolize the end of a difficult period or a need for care in sensitive conversations.',
    numbers: ['06', '69', '606'],
    // https://dream.thdata.co/ghost/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันเห็นกระสือ',
    englishTitle: 'Krasue',
    terms: ['กระสือ', 'ผีกระสือ'],
    meaning:
        'ในเรื่องเล่าพื้นบ้าน การพบกระสือในฝันมักถูกใช้เตือนให้ดูแลทรัพย์สินที่ใช้ร่วมกันในบ้าน',
    englishMeaning:
        'The floating spirit of Thai folklore is read as a reminder to look after shared belongings.',
    numbers: ['50', '80', '840'],
    // https://dream.thdata.co/krasue/
  ),
  DreamEntry(
    category: DreamCategory.spirit,
    title: 'ฝันว่าไปงานศพ',
    englishTitle: 'Funeral',
    terms: ['งานศพ', 'ไปงานศพ', 'ร่วมงานศพ', 'งานเผาศพ', 'เผาศพ'],
    meaning:
        'งานอำลาในฝันมีคำอ่านแบบฝันกลับ บางตำรามองว่าเป็นจังหวะที่จะได้ข่าวดีจากงานหรือการค้าขาย',
    englishMeaning:
        'A funeral is sometimes read in reverse as welcome news about work or trade.',
    numbers: ['47', '27', '753'],
    // https://dream.thdata.co/funeral/
  ),
  DreamEntry(
    category: DreamCategory.self,
    title: 'ฝันว่าฟันหลุด',
    englishTitle: 'Losing teeth',
    terms: [
      'ฟันหลุด',
      'ฟันหัก',
      'ฟันร่วง',
      'ฟันแตก',
      'ฟันหน้าหลุด',
      'ฟันบนหลุด',
      'ฟันล่างหลุด',
      'teeth falling out',
      'tooth loss',
    ],
    meaning:
        'ฟันที่หลุดไปมักถูกใช้แทนความกลัวว่าจะต้องห่างจากคนหรือสิ่งที่รัก ฝันนี้ชวนให้นึกถึงความผูกพันที่อยากรักษาไว้',
    englishMeaning:
        'A lost tooth can reflect concern about separation from someone or something important to you.',
    numbers: ['03', '50', '035'],
    // https://dream.thdata.co/tooth-loss/
  ),
  DreamEntry(
    category: DreamCategory.self,
    title: 'ฝันว่าผมร่วง',
    englishTitle: 'Hair loss',
    terms: ['ผมร่วง', 'ผมหลุด', 'หัวล้าน', 'ผมร่วงเป็นกระจุก'],
    meaning:
        'ความเชื่อหนึ่งมองว่าเส้นผมที่ร่วงสะท้อนความไม่ลงรอยในบ้าน โดยเฉพาะเรื่องที่คนต่างวัยมองไม่เหมือนกัน',
    englishMeaning:
        'Falling hair is sometimes associated with tensions between generations in a household.',
    numbers: ['19', '18', '196'],
    // https://dream.thdata.co/hair-loss/
  ),
  DreamEntry(
    category: DreamCategory.self,
    title: 'ฝันเห็นเลือด',
    englishTitle: 'Blood',
    terms: ['เลือด', 'เลือดออก', 'เลือดไหล', 'เลือดกำเดา', 'bleeding'],
    meaning:
        'บางตำราถือภาพเลือดเป็นฝันกลับ หมายถึงการผ่านช่วงที่ติดขัดหรือมีคนไกลส่งข่าวดีมา',
    englishMeaning:
        'Blood can be read in reverse as the passing of a difficult period or good news from far away.',
    numbers: ['76', '78', '025'],
    // https://dream.thdata.co/blood/
  ),
  DreamEntry(
    category: DreamCategory.self,
    title: 'ฝันเห็นอุจจาระ',
    englishTitle: 'Feces',
    terms: ['อุจจาระ', 'ขี้', 'อึ', 'เหยียบขี้', 'ขี้เต็มห้องน้ำ', 'poop'],
    meaning:
        'คำทำนายพื้นบ้านมีสองแนว บางคนโยงฝันนี้กับการได้ทรัพย์ ขณะที่อีกแนวให้ระวังเรื่องคำครหาจากคนรอบตัว',
    englishMeaning:
        'Readings vary between an unexpected gain and a caution about gossip.',
    numbers: ['14', '44', '556'],
    // https://dream.thdata.co/feces/
  ),
  DreamEntry(
    category: DreamCategory.self,
    title: 'ฝันว่าตัวเองตาย',
    englishTitle: 'Your own death',
    terms: [
      'ตัวเองตาย',
      'ตนเองตาย',
      'เราตาย',
      'ตัวเองเสียชีวิต',
      'ฉันตาย',
      'i died',
    ],
    meaning:
        'ในตำราฝันกลับ ความตายของตัวเองใช้แทนการสิ้นสุดของปัญหาเดิมและการเปิดทางให้ชีวิตบทใหม่',
    englishMeaning:
        'In a reversal reading, your own death symbolizes the end of an old problem and a new chapter.',
    numbers: ['07', '04', '047'],
    // https://dream.thdata.co/self-death/
  ),
  DreamEntry(
    category: DreamCategory.self,
    title: 'ฝันว่าโดนยิง',
    englishTitle: 'Being shot',
    terms: ['โดนยิง', 'ถูกยิง', 'ถูกปืนยิง', 'โดนปืนยิง', 'คนยิง', 'got shot'],
    meaning:
        'เหตุการณ์กะทันหันในฝันนี้เปรียบกับความวุ่นวายที่มีคนยื่นมือเข้ามาช่วย โดยเฉพาะญาติผู้ใหญ่',
    englishMeaning:
        'The sudden shock can represent a difficult situation made easier by a relative or mentor.',
    numbers: ['19', '91', '119'],
    // https://dream.thdata.co/shot/
  ),
  DreamEntry(
    category: DreamCategory.self,
    title: 'ฝันว่าถูกตำรวจจับ',
    englishTitle: 'Being arrested',
    terms: ['ตำรวจจับ', 'โดนตำรวจจับ', 'ถูกจับ', 'ตำรวจ', 'arrested'],
    meaning:
        'การถูกหยุดไว้ในฝันอาจแทนจุดเปลี่ยนที่ต้องตัดสินใจครั้งสำคัญ หรือทบทวนสิ่งที่ทำลงไป',
    englishMeaning:
        'Being stopped by police may symbolize a turning point that calls for a considered decision.',
    numbers: ['05', '25', '020'],
    // https://dream.thdata.co/police/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันเห็นทอง',
    englishTitle: 'Gold',
    terms: ['ทอง', 'ทองคำ', 'ทองรูปพรรณ'],
    meaning:
        'ตำราบางเล่มโยงทองกับคนที่เข้ามาช่วยเหลือ ขณะที่อีกแนวมองว่าเรื่องเล็กระหว่างคนสนิทอาจกลายเป็นความเข้าใจผิด',
    englishMeaning:
        'Gold may suggest help from others, though some readings point to a possible misunderstanding among friends.',
    numbers: ['03', '47', '31'],
    // https://www.sanook.com/horoscope/240197/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่าได้ทอง',
    englishTitle: 'Receiving gold',
    terms: [
      'ได้ทอง',
      'มีคนให้ทอง',
      'เก็บทองได้',
      'ได้ทองคำ',
      'คนเอาทองมาให้',
      'got gold',
    ],
    meaning:
        'การมีทองอยู่ในมือหลังจากมีคนมอบให้เปรียบกับผลสำเร็จของเรื่องที่ทุ่มเททำมานาน',
    englishMeaning:
        'Receiving gold traditionally represents recognition for sustained effort.',
    numbers: ['75', '32', '79'],
    // https://www.sanook.com/horoscope/240197/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่าได้ทองคำแท่ง',
    englishTitle: 'Gold bar',
    terms: ['ทองแท่ง', 'ทองคำแท่ง', 'ได้ทองคำแท่ง', 'ได้ทองแท่ง'],
    meaning:
        'ทองแท่งในฝันมักโยงกับความโล่งใจหลังจากแบกเรื่องหนักไว้ หรือเริ่มเห็นวิธีคลี่คลายปัญหา',
    englishMeaning:
        'A gold bar is associated with relief after a long period of worry.',
    numbers: ['60', '30', '01'],
    // https://www.sanook.com/horoscope/240197/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่าซื้อทอง',
    englishTitle: 'Buying gold',
    terms: ['ซื้อทอง', 'ไปซื้อทอง', 'ได้ซื้อทอง'],
    meaning:
        'การเลือกซื้อทองมักอ่านว่าอาจมีคนเข้ามาช่วยในเวลาที่ต้องการ ทั้งคนรู้จักและคนที่เพิ่งพบกัน',
    englishMeaning:
        'Buying gold can suggest unexpected assistance from a friend or a stranger.',
    numbers: ['36', '90', '42'],
    // https://www.sanook.com/horoscope/240197/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่าได้ใส่แหวนทอง',
    englishTitle: 'Wearing a gold ring',
    terms: ['แหวนทอง', 'ใส่แหวน', 'สวมแหวน', 'ได้แหวนทอง', 'gold ring'],
    meaning:
        'แหวนที่สวมอยู่บนนิ้วเป็นภาพแทนความผูกพัน บางคนโยงกับการพบคู่หรือข่าวน่ายินดีในครอบครัว',
    englishMeaning:
        'A ring on your finger represents commitment or a happy development in family life.',
    numbers: ['09', '08', '209'],
    // https://dream.thdata.co/gold-ring/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่ามีคนให้เงิน',
    englishTitle: 'Receiving money',
    terms: [
      'คนให้เงิน',
      'ได้เงิน',
      'มีคนเอาเงินมาให้',
      'เงิน',
      'ธนบัตร',
      'money',
    ],
    meaning:
        'ความหมายขึ้นกับว่าใครเป็นคนส่งเงินให้ บางตำราชวนให้คิดถึงภาระหรือข้อตกลงที่อาจมาพร้อมความช่วยเหลือ',
    englishMeaning:
        'The identity of the giver matters. Some readings emphasize obligations that can come with an offer of help.',
    numbers: ['66'],
    // https://dream.thdata.co/money-received/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่ากระเป๋าเงินหาย',
    englishTitle: 'Lost wallet',
    terms: [
      'กระเป๋าเงินหาย',
      'กระเป๋าตังหาย',
      'กระเป๋าตังค์หาย',
      'กระเป๋าสตางค์หาย',
      'ทำกระเป๋าหาย',
      'wallet missing',
    ],
    meaning:
        'กระเป๋าที่หาไม่พบในฝันมักสื่อถึงความกังวลว่าจะเสียของมีค่า หรือไว้ใจคนอื่นให้ดูแลสิ่งสำคัญมากไป',
    englishMeaning:
        'A missing wallet may reflect concern about losing something valuable or entrusting it to someone else.',
    numbers: ['37', '06', '084'],
    // https://dream.thdata.co/wallet-lost/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่ารองเท้าหาย',
    englishTitle: 'Lost shoes',
    terms: ['รองเท้าหาย', 'หารองเท้าไม่เจอ', 'ทำรองเท้าหาย', 'missing shoes'],
    meaning:
        'แม้ในฝันจะต้องตามหารองเท้า ตำรากลับเชื่อมโยงกับการได้พบปะเพื่อนหรือญาติที่ห่างกันไป',
    englishMeaning:
        'Looking for missing shoes is traditionally linked to meeting friends or relatives again.',
    numbers: ['75', '76', '83'],
    // https://dream.thdata.co/shoes-lost/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูเห่า',
    englishTitle: 'Cobra',
    terms: ['งูเห่า', 'งูแผ่แม่เบี้ย'],
    meaning:
        'งูเห่าในฝันมักเป็นภาพเตือนเรื่องคำพูด โดยเฉพาะเวลาที่ทั้งสองฝ่ายต่างอยากให้อีกคนฟัง',
    englishMeaning:
        'A cobra is a reminder to choose words carefully when two people both want to be heard.',
    numbers: ['59', '09'],
    // https://www.sanook.com/horoscope/227121/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูเห่าหลายตัว',
    englishTitle: 'Many cobras',
    terms: ['งูเห่าหลายตัว', 'ฝูงงูเห่า', 'งูเห่าเยอะ'],
    meaning:
        'เมื่อเห็นงูเห่ามากกว่าหนึ่งตัว ตำราชวนให้เว้นจังหวะและพิจารณาแผนเดิมให้รอบด้านอีกครั้ง',
    englishMeaning:
        'Several cobras suggest pausing to reconsider a plan before acting.',
    numbers: ['45', '54', '74'],
    // https://www.sanook.com/horoscope/227121/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันเห็นงูเห่าตัวใหญ่',
    englishTitle: 'Large cobra',
    terms: ['งูเห่าตัวใหญ่', 'งูเห่าใหญ่', 'big cobra'],
    meaning:
        'งูเห่าขนาดใหญ่มีคำอ่านหนึ่งว่าอาจมีข่าวคราวจากญาติหรือเพื่อนที่อยู่ห่างไกล',
    englishMeaning:
        'A large cobra can symbolize a message arriving from distant friends or family.',
    numbers: ['35', '53', '73'],
    // https://www.sanook.com/horoscope/227121/
  ),
  DreamEntry(
    category: DreamCategory.animals,
    title: 'ฝันว่าถูกงูเห่ากัด',
    englishTitle: 'Cobra bite',
    terms: ['งูเห่ากัด', 'งูเห่าฉก', 'โดนงูเห่ากัด'],
    meaning:
        'รอยกัดจากงูเห่ามีคำทำนายเฉพาะที่โยงกับการแบ่งปันผลจากสิ่งที่ลงมือทำร่วมกับเพื่อน',
    englishMeaning:
        'A cobra bite has a distinct reading about sharing the rewards of a joint effort with friends.',
    numbers: ['55', '56', '76'],
    // https://www.sanook.com/horoscope/227121/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าแต่งงาน',
    englishTitle: 'Getting married',
    terms: [
      'แต่งงาน',
      'ได้แต่งงาน',
      'ตัวเองแต่งงาน',
      'เข้าพิธีแต่งงาน',
      'marriage',
    ],
    meaning:
        'การเป็นคนเข้าพิธีเองในฝันมักถูกอ่านว่ามีหลายเรื่องให้รับผิดชอบ โดยเฉพาะการแบ่งเวลาให้คนรักกับงาน',
    englishMeaning:
        'Being the one getting married can reflect competing responsibilities in work and love.',
    numbers: ['22', '66', '265'],
    // https://www.sanook.com/horoscope/171353/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าไปงานแต่งงาน',
    englishTitle: 'Attending a wedding',
    terms: [
      'ไปงานแต่ง',
      'ไปร่วมงานแต่ง',
      'งานแต่ง',
      'งานแต่งงาน',
      'งานวิวาห์',
      'wedding',
    ],
    meaning:
        'เมื่ออยู่ในงานในฐานะแขก คำทำนายจะเน้นโอกาสได้รู้จักผู้คนใหม่ ๆ และขยายวงเพื่อน',
    englishMeaning:
        'As a wedding guest, the emphasis is on meeting new people and expanding your social circle.',
    numbers: ['26', '27', '276'],
    // https://www.sanook.com/horoscope/171353/
  ),
  DreamEntry(
    category: DreamCategory.people,
    title: 'ฝันว่าแต่งงานกับแฟนเก่า',
    englishTitle: 'Marrying an ex',
    terms: ['แต่งงานกับแฟนเก่า', 'แต่งงานกับคนรักเก่า', 'แต่งกับแฟนเก่า'],
    meaning:
        'การเข้าพิธีกับคนรักในอดีตมีคำอ่านเรื่องการย้ายไปสู่สภาพแวดล้อมใหม่ที่เหมาะกับตัวเองมากขึ้น',
    englishMeaning:
        'Marrying a former partner can stand for a move toward surroundings that suit you better.',
    numbers: ['40', '06', '844'],
    // https://www.sanook.com/horoscope/171353/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่าถูกหวย',
    englishTitle: 'Winning the lottery',
    terms: [
      'ถูกหวย',
      'ถูกลอตเตอรี่',
      'ถูกล๊อตเตอรี่',
      'ถูกล็อตเตอรี่',
      'ถูกสลาก',
      'ถูกรางวัล',
      'หวย',
      'lottery win',
    ],
    meaning:
        'ฝันนี้มักอ่านกลับด้าน ความดีใจที่ได้เงินในฝันอาจสะท้อนรายจ่ายที่นึกไม่ถึงหรือเรื่องงานที่ต้องย้อนกลับมาแก้',
    englishMeaning:
        'A dream win is sometimes read in reverse as an unexpected expense or a task that needs another look.',
    numbers: ['23', '42', '520'],
    // https://www.sanook.com/horoscope/173861/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่าถูกรางวัลที่หนึ่ง',
    englishTitle: 'Winning first prize',
    terms: [
      'ถูกรางวัลที่1',
      'ถูกรางวัลที่หนึ่ง',
      'ถูกหวยรางวัลที่1',
      'ถูกลอตเตอรี่รางวัลที่1',
      'ถูกหวยรางวัลที่หนึ่ง',
      'รางวัลที่หนึ่ง',
      'รางวัลที่1',
      'first prize',
    ],
    meaning:
        'รางวัลใหญ่ในฝันมีคำอ่านหนึ่งว่าอาจได้รับสิ่งที่คาดไม่ถึงจากแดนไกล เช่น ของฝากหรือข่าวที่รอมานาน',
    englishMeaning:
        'A first prize can represent something unexpected arriving from afar, such as a gift or long-awaited news.',
    numbers: ['47', '07', '72'],
    // https://www.sanook.com/horoscope/173861/
  ),
  DreamEntry(
    category: DreamCategory.wealth,
    title: 'ฝันว่าซื้อลอตเตอรี่',
    englishTitle: 'Buying a lottery ticket',
    terms: [
      'ซื้อลอตเตอรี่',
      'ซื้อหวย',
      'ซื้อสลาก',
      'ซื้อล็อตเตอรี่',
      'ซื้อล็อตเตอรี',
      'lottery ticket',
    ],
    meaning:
        'การเลือกซื้อสลากในฝันเชื่อมกับการเปลี่ยนบทบาทในงาน หรือการขยับไปทำงานกับคนกลุ่มใหม่',
    englishMeaning:
        'Choosing a ticket may symbolize taking a different role at work or joining a new team.',
    numbers: ['04', '33', '02'],
    // https://www.sanook.com/horoscope/173861/
  ),
];
