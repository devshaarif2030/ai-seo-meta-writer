<?php
/**
 * Demo content for the WordPress Playground live demo.
 * Fictional coffee roaster "Fieldstone Coffee Co.". Not a real business.
 * Only runs when called on purpose: aimw_demo_setup().
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * Create demo posts and pages. Safe to run twice.
 *
 * @param bool $demo_mode Switch the plugin to Demo mode (no AI) so visitors can try it without a key.
 */
function aimw_demo_setup( $demo_mode = false ) {
	if ( get_option( 'aimw_demo_done' ) ) {
		return;
	}
	update_option( 'blogname', 'Fieldstone Coffee' );
	update_option( 'blogdescription', 'Small-batch coffee, roasted weekly' );

	$cats = array();
	foreach ( array( 'Brewing Guides', 'Coffee Basics', 'Recipes' ) as $name ) {
		$t              = term_exists( $name, 'category' );
		$t              = $t ? $t : wp_insert_term( $name, 'category' );
		$cats[ $name ]  = (int) ( is_array( $t ) ? $t['term_id'] : $t );
	}

	$p = static function ( $text ) {
		$out = '';
		foreach ( $text as $para ) {
			$out .= "<!-- wp:paragraph -->\n<p>" . $para . "</p>\n<!-- /wp:paragraph -->\n\n";
		}
		return $out;
	};

	$posts = array(
		array(
			'How to Brew Pour-Over Coffee at Home',
			'Brewing Guides',
			array(
				'Pour-over gives you a clean, bright cup and full control over every variable. All you need is a dripper, a paper filter, a kettle, a scale and freshly ground coffee.',
				'Start with a ratio of 1:16. For one mug that is 20 grams of coffee to 320 grams of water. Grind medium-fine, about like table salt. Heat the water to 93 to 96 °C (200 to 205 °F).',
				'Rinse the filter with hot water, add the coffee and pour about 40 grams of water to let it bloom for 30 to 45 seconds. Then pour slowly in circles until you reach 320 grams. The whole brew should take around three minutes.',
				'If it tastes sour, grind finer. If it tastes bitter or dry, grind coarser. Change one thing at a time and you will dial it in within a few mornings.',
			),
		),
		array(
			'French Press vs AeroPress: Which One Fits Your Morning?',
			'Brewing Guides',
			array(
				'Both brewers are cheap, durable and forgiving, but they make very different coffee.',
				'The French press is a full-immersion brewer with a metal filter. It gives a heavy, rich body with some fine sediment. It is great for brewing two to four cups at once.',
				'The AeroPress uses a paper filter and a little pressure. The cup is cleaner and lighter, and it travels well. It brews one cup at a time and is very quick to clean.',
				'Pick the French press if you share coffee and like body. Pick the AeroPress if you brew for one, travel, or want a cleaner cup.',
			),
		),
		array(
			'Light vs Dark Roast: What Actually Changes',
			'Coffee Basics',
			array(
				'Roast level changes flavor more than almost anything else. Light roasts keep more of the bean\'s origin character: fruit, florals and acidity. Dark roasts trade those for roasty, chocolate and smoky notes with a heavier body.',
				'A common myth is that dark roast has much more caffeine. By weight the difference is small. If you measure by scoop, light roast can even come out slightly ahead because the beans are denser.',
				'If you drink your coffee black, try a light or medium roast first. If you add milk, a medium-dark roast holds up better.',
			),
		),
		array(
			'How to Store Coffee Beans So They Stay Fresh',
			'Coffee Basics',
			array(
				'Coffee has four enemies: air, light, heat and moisture. Keep beans in an airtight, opaque container at room temperature, away from the stove.',
				'Buy whole beans and grind right before brewing. Ground coffee loses aroma within minutes.',
				'Most beans taste best between 5 and 30 days after roasting. Skip the fridge, because condensation and odors do more harm than good. Freezing works only for sealed bags you will not open for a while.',
			),
		),
		array(
			'Why Grind Size Matters More Than Your Brewer',
			'Brewing Guides',
			array(
				'Grind size controls how fast water pulls flavor out of the coffee. Too fine and the cup turns bitter. Too coarse and it tastes thin and sour.',
				'Each brewer has a sweet spot: fine for espresso, medium-fine for pour-over, medium for drip machines and coarse for French press and cold brew.',
				'A burr grinder gives even particles, which is why it improves almost every cup. If you upgrade one thing in your setup, upgrade the grinder.',
			),
		),
		array(
			'Cold Brew Concentrate: A Simple Weekend Recipe',
			'Recipes',
			array(
				'Cold brew is smooth, low in acidity and easy to make in a big batch.',
				'Mix 100 grams of coarsely ground coffee with 500 grams of cold water in a jar. Stir, cover and leave it in the fridge for 16 to 18 hours.',
				'Strain through a paper filter or a fine cloth. You now have a concentrate. Dilute it 1:1 with water or milk and pour over ice. It keeps for about a week in the fridge.',
			),
		),
		array(
			'What "Single Origin" Means on a Coffee Bag',
			'Coffee Basics',
			array(
				'Single origin means the coffee comes from one place. That can be one country, one region, or even one farm or cooperative.',
				'The benefit is traceability and a distinct flavor that reflects where it was grown. A washed coffee from Ethiopia can taste like jasmine and lemon, while one from Brazil leans toward nuts and chocolate.',
				'Blends mix several origins to get a balanced, consistent taste. Neither is better. Single origins are for exploring, blends are for every day.',
			),
		),
		array(
			'Decaf Done Right: How the Swiss Water Process Works',
			'Coffee Basics',
			array(
				'The Swiss Water Process removes caffeine using only water, temperature and time, with no chemical solvents.',
				'Green beans are soaked in water that is already saturated with coffee flavor compounds but has no caffeine. Because only caffeine can move out, the beans keep most of their flavor.',
				'The result is 99.9 percent caffeine-free coffee that still tastes like coffee. It is a good choice for an evening cup.',
			),
		),
		array(
			'Five Common Espresso Mistakes and How to Fix Them',
			'Brewing Guides',
			array(
				'Most bad espresso comes from a few repeat mistakes. The good news is they are easy to fix.',
				'One: stale beans. Use coffee roasted in the last month. Two: uneven tamping. Level the bed and press firmly and straight. Three: no scale. Weigh the dose and the shot, starting at 18 grams in and 36 grams out.',
				'Four: changing several things at once. Adjust only the grind until the shot runs in 25 to 30 seconds. Five: a cold machine. Let it heat for at least 15 minutes and run a blank shot to warm the group head.',
			),
		),
		array(
			'Iced Oat Milk Latte at Home',
			'Recipes',
			array(
				'An iced latte at home costs a fraction of the cafe price and takes two minutes.',
				'Brew a double shot of espresso or 60 ml of strong AeroPress coffee. Fill a glass with ice, pour in 150 ml of cold oat milk, then add the coffee on top.',
				'For a little sweetness, stir a teaspoon of maple syrup into the hot coffee before pouring. Barista-style oat milk gives the creamiest result.',
			),
		),
	);

	$ids = array();
	foreach ( $posts as $i => $post ) {
		$ids[] = wp_insert_post(
			array(
				'post_title'    => $post[0],
				'post_content'  => $p( $post[2] ),
				'post_status'   => 'publish',
				'post_category' => array( $cats[ $post[1] ] ),
				'post_date'     => gmdate( 'Y-m-d H:i:s', time() - ( $i + 1 ) * 3 * DAY_IN_SECONDS ),
			)
		);
	}

	$pages = array(
		array(
			'About Us',
			array(
				'Fieldstone Coffee is a small roastery. We roast in small batches every week and ship within two days of roasting.',
				'We buy green coffee from importers who share farm-level information, and we print the origin, process and roast date on every bag.',
			),
		),
		array(
			'Wholesale for Cafes',
			array(
				'We supply cafes, restaurants and offices with fresh roasted coffee on a weekly or biweekly schedule.',
				'Wholesale partners get a house blend or rotating single origins, barista training on request and free samples before the first order. Send us a message to get a price list.',
			),
		),
		array(
			'Coffee Subscription',
			array(
				'Get fresh coffee delivered every two or four weeks. Pick whole bean or ground, choose a roast style, and skip or cancel any time from your account.',
				'Every bag is roasted to order, so it arrives at its best.',
			),
		),
		array(
			'Shipping and Returns',
			array(
				'Orders ship within two business days of roasting. You will get a tracking link by email as soon as your order leaves the roastery.',
				'If something is wrong with your order, contact us within 14 days and we will replace it or refund you.',
			),
		),
	);
	foreach ( $pages as $page ) {
		wp_insert_post(
			array(
				'post_title'   => $page[0],
				'post_content' => $p( $page[1] ),
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);
	}

	// Two posts already have SEO meta, so the "missing" filter has something to filter out.
	update_post_meta( $ids[0], 'rank_math_title', 'Pour-Over Coffee at Home: A Simple Guide %sep% %sitename%' );
	update_post_meta( $ids[0], 'rank_math_description', 'Brew clean, bright pour-over coffee at home with a 1:16 ratio, the right grind and a three-minute pour. Easy steps for beginners.' );
	update_post_meta( $ids[0], 'rank_math_focus_keyword', 'pour-over coffee' );
	update_post_meta( $ids[2], 'rank_math_focus_keyword', 'light vs dark roast' );

	wp_delete_post( 1, true ); // Hello world.
	wp_delete_post( 2, true ); // Sample page.

	if ( $demo_mode && class_exists( 'AIMW_Settings' ) ) {
		$settings             = AIMW_Settings::get();
		$settings['provider'] = 'demo';
		update_option( AIMW_Settings::OPTION, $settings, false );
	}

	update_option( 'aimw_demo_done', 1 );
}
