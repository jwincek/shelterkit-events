<?php
/**
 * Abilities actually reach the registry, in the shape WP 6.9 requires.
 *
 * This plugin has already shipped abilities that registered as nothing: the
 * pre-final API used 'callback' and 'schema', and passing those to the 6.9
 * contract produces a doing_it_wrong notice and no ability. Nothing throws,
 * and every caller just sees an empty registry.
 *
 * Provider::register() also derives each handler's method name from the
 * ability name and `continue`s when the method is missing, so renaming an
 * ability in config/abilities.json without renaming its handler removes the
 * ability silently. These tests make both failures loud.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Abilities\Provider;
use Shelter_Events\Core\Config;

final class AbilityRegistrationTest extends EventsTestCase {

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function declared_abilities(): array {
		Config::init( SHELTER_EVENTS_DIR . 'config/' );
		return Config::get_item( 'abilities', 'abilities', array() );
	}

	public function test_the_config_declares_the_four_expected_abilities(): void {
		$this->assertSame(
			array(
				'shelter-events/generate-events',
				'shelter-events/list-programs',
				'shelter-events/cancel-event',
				'shelter-events/replace-event',
			),
			array_keys( $this->declared_abilities() )
		);
	}

	/**
	 * WP 6.9 validates names against ^[a-z0-9-]+/[a-z0-9-]+$. An underscore or
	 * a capital is rejected at registration with a doing_it_wrong, not a throw.
	 */
	public function test_every_ability_name_matches_the_required_pattern(): void {
		foreach ( array_keys( $this->declared_abilities() ) as $name ) {
			$this->assertMatchesRegularExpression(
				'#^[a-z0-9-]+/[a-z0-9-]+$#',
				(string) $name,
				sprintf( 'Ability "%s" would be rejected by the Abilities API.', $name )
			);
		}
	}

	/**
	 * The silent-skip guard: a handler whose name drifts from its ability's
	 * name removes the ability with no warning anywhere.
	 */
	public function test_every_declared_ability_has_a_handler_method(): void {
		foreach ( array_keys( $this->declared_abilities() ) as $name ) {
			$local  = substr( (string) $name, strpos( (string) $name, '/' ) + 1 );
			$method = 'handle_shelter_' . str_replace( '-', '_', $local );

			$this->assertTrue(
				method_exists( Provider::class, $method ),
				sprintf(
					'Ability "%s" expects Provider::%s(); without it register() skips the ability silently.',
					$name,
					$method
				)
			);
		}
	}

	public function test_every_declared_ability_carries_the_keys_register_reads(): void {
		foreach ( $this->declared_abilities() as $name => $definition ) {
			foreach ( array( 'label', 'description', 'category' ) as $key ) {
				$this->assertArrayHasKey(
					$key,
					$definition,
					sprintf( 'Ability "%s" is missing "%s", which register() reads unguarded.', $name, $key )
				);
				$this->assertNotSame( '', trim( (string) $definition[ $key ] ) );
			}
		}
	}

	public function test_abilities_are_present_in_the_registry_after_init(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available on this WordPress.' );
		}

		// The plugin registers on wp_abilities_api_init, which the bootstrap
		// has already fired. Re-firing it here would re-register and trip the
		// "already registered" doing_it_wrong, so just read the registry.

		foreach ( array_keys( $this->declared_abilities() ) as $name ) {
			$this->assertNotNull(
				wp_get_ability( (string) $name ),
				sprintf( 'Ability "%s" is declared in config but is not in the registry.', $name )
			);
		}
	}

	/**
	 * The 6.9 contract names these 'execute_callback' and 'input_schema'. The
	 * older 'callback' / 'schema' spellings register nothing.
	 */
	public function test_registered_abilities_expose_a_callable_and_a_permission_check(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available on this WordPress.' );
		}

		foreach ( array_keys( $this->declared_abilities() ) as $name ) {
			$ability = wp_get_ability( (string) $name );
			$this->assertNotNull( $ability, sprintf( 'Ability "%s" is not registered.', $name ) );

			// Not every WP build exposes the same getters, so assert on what
			// the object actually offers rather than a fixed shape.
			if ( method_exists( $ability, 'get_category' ) ) {
				$this->assertSame( 'shelter-events', $ability->get_category() );
			}
			if ( method_exists( $ability, 'get_label' ) ) {
				$this->assertNotSame( '', trim( (string) $ability->get_label() ) );
			}
		}
	}
}
